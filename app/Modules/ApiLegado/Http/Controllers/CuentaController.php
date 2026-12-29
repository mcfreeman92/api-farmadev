<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Accion;
use App\Modules\ApiLegado\Http\Middleware\OperarComoCliente;
use App\Modules\ApiLegado\Notificaciones\NuevoRegistroCliente;
use App\Modules\ApiLegado\Recursos\UsuarioRecurso;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Modulo;
use App\Modules\Sistema\Acceso\RolFijo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as ReglaPassword;
use Throwable;

/**
 * Cuenta del cliente en la API legado: ingresar, registrarse, perfil,
 * contraseña y salir. Mismas rutas y respuestas que el backend anterior,
 * sin sus fallas: no se manda la contraseña por correo, el inicio con Google
 * valida el token y el inicio de sesión tiene límite de intentos.
 */
final class CuentaController extends Controller
{
    private const DENEGADO = 'El acceso ha sido denegado. Contacte al administrador.';

    public function ingresar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $clave = 'api-ingresar:'.Str::lower($datos['email']).'|'.$request->ip();
        $intentos = max(1, (int) config('farmadev.api_legado.intentos_ingreso', 5));

        if (RateLimiter::tooManyAttempts($clave, $intentos)) {
            return response()->json([
                'msg' => 'Demasiados intentos. Intenta de nuevo en '.RateLimiter::availableIn($clave).' segundos.',
            ], 429);
        }

        $usuario = User::query()->where('email', $datos['email'])->first();

        if (! $usuario instanceof User || ! Hash::check($datos['password'], $usuario->password)) {
            RateLimiter::hit($clave);

            return response()->json(['msg' => 'Credenciales Incorrectas'], 401);
        }

        RateLimiter::clear($clave);

        if (! $usuario->puedeEntrarAlEcommerce() && ! $usuario->puedeOperarComoClientes()) {
            return response()->json(['msg' => self::DENEGADO], 403);
        }

        return $this->sesion($usuario);
    }

    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'apellidos' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', ReglaPassword::min(8)],
            'num_ciente' => ['nullable', 'string', 'max:50', 'unique:clientes,numero'],
            'celular' => ['required', 'string', 'max:20'],
            'telefono' => ['required', 'string', 'max:20'],
            'nombre_farmacia' => ['required', 'string', 'max:255'],
            'rfc' => ['required', 'string', 'max:13'],
            'suc_id' => ['required', 'integer', Rule::exists('sucursales', 'id')->where('activa', true)],
            'ruta' => ['nullable', 'integer', Rule::exists('rutas', 'id')->where('activa', true)],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $usuario = DB::transaction(function () use ($datos, $request) {
            $usuario = User::query()->create([
                'name' => $datos['name'],
                'email' => $datos['email'],
                'password' => $datos['password'],
                'sucursal_id' => $datos['suc_id'],
                'activo' => true,
                'avatar' => $this->guardarAvatar($request->file('avatar')),
            ]);

            $usuario->assignRole(RolFijo::Cliente->value);

            Cliente::query()->create([
                'user_id' => $usuario->id,
                'numero' => $datos['num_ciente'] ?? null,
                'apellidos' => $datos['apellidos'],
                'nombre_farmacia' => $datos['nombre_farmacia'],
                'rfc' => Str::upper($datos['rfc']),
                'celular' => $datos['celular'],
                'telefono' => $datos['telefono'],
                'ruta_id' => $datos['ruta'] ?? null,
                'estado' => EstadoCliente::Pendiente,
            ]);

            return $usuario;
        });

        $this->avisarAprobadores($usuario);

        return response()->json([
            'msg' => 'Registro completado. Por favor espera la aprobación de tu cuenta.',
            'user_id' => $usuario->id,
        ], 201);
    }

    /**
     * El backend anterior generaba una contraseña y la mandaba por correo.
     * Ahora se manda un enlace para que el cliente elija una nueva, y la
     * respuesta es la misma exista o no el correo.
     */
    public function recuperarPass(Request $request): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $clave = 'api-recuperar:'.$request->ip();

        if (! RateLimiter::tooManyAttempts($clave, 5)) {
            RateLimiter::hit($clave, 300);
            Password::broker()->sendResetLink(['email' => $datos['email']]);
        }

        return response()->json([
            'msg' => 'Si el correo está registrado, te enviamos un enlace para cambiar tu contraseña.',
        ]);
    }

    public function restablecerPass(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'confirmed', ReglaPassword::min(8)],
        ]);

        $estado = Password::broker()->reset($datos, function (User $usuario, string $password) {
            $usuario->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $usuario->tokens()->delete();
        });

        if ($estado !== Password::PASSWORD_RESET) {
            return response()->json(['msg' => 'El enlace ya no es válido. Pide uno nuevo.', 'code' => 'token-invalido'], 422);
        }

        return response()->json(['msg' => 'Contraseña Modificada']);
    }

    public function perfil(Request $request): UsuarioRecurso
    {
        return UsuarioRecurso::make($this->usuario($request));
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json(UsuarioRecurso::make($this->usuario($request))->resolve($request));
    }

    public function editarPerfil(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255'],
            'apellidos' => ['sometimes', 'nullable', 'string', 'max:255'],
            'apellido' => ['sometimes', 'nullable', 'string', 'max:255'],
            'celular' => ['sometimes', 'nullable', 'string', 'max:20'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:20'],
            'nombre_farmacia' => ['sometimes', 'nullable', 'string', 'max:255'],
            'password' => ['sometimes', 'string', ReglaPassword::min(8)],
            'avatar' => ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if ($datos === []) {
            return response()->json(['msg' => 'No se han enviados parametros para editar']);
        }

        if (isset($datos['email']) && $datos['email'] !== $usuario->email
            && User::query()->where('email', $datos['email'])->exists()) {
            return response()->json(['msg' => 'Este correo se encuentra actualmante en uso'], 422);
        }

        DB::transaction(function () use ($usuario, $datos, $request) {
            $usuario->fill(array_intersect_key($datos, array_flip(['name', 'email', 'password'])));

            if ($request->hasFile('avatar')) {
                $this->reemplazarAvatar($usuario, $request->file('avatar'));
            }

            $usuario->save();

            if (isset($datos['password'])) {
                $usuario->tokens()->where('id', '!=', $usuario->currentAccessToken()->getKey())->delete();
            }

            $cliente = $usuario->cliente;

            if ($cliente instanceof Cliente) {
                $apellidos = $datos['apellidos'] ?? $datos['apellido'] ?? null;
                $cliente->fill(array_filter([
                    'apellidos' => $apellidos,
                    'celular' => $datos['celular'] ?? null,
                    'telefono' => $datos['telefono'] ?? null,
                    'nombre_farmacia' => $datos['nombre_farmacia'] ?? null,
                ], fn ($valor) => $valor !== null))->save();
            }
        });

        return response()->json(['msg' => 'Usuario Editado', 'user' => UsuarioRecurso::make($usuario->fresh())]);
    }

    public function subirAvatar(Request $request): JsonResponse
    {
        if (! $request->hasFile('avatar')) {
            return response()->json(['msg' => 'Ha ocurrido un error: No se ha recibido un archivo '], 422);
        }

        $request->validate(['avatar' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        $usuario = $this->usuario($request);
        $this->reemplazarAvatar($usuario, $request->file('avatar'));
        $usuario->save();

        return response()->json(['msg' => 'Avatar Editado']);
    }

    public function cambiarPass(Request $request): JsonResponse
    {
        $datos = $request->validate(['password' => ['required', 'string', ReglaPassword::min(8)]]);
        $usuario = $this->usuario($request);

        $usuario->forceFill(['password' => $datos['password']])->save();
        $usuario->tokens()->where('id', '!=', $usuario->currentAccessToken()->getKey())->delete();

        // Así respondía el backend anterior: el 200 quedó dentro del cuerpo.
        return response()->json(['msg' => 'Contraseña Modificada', 0 => 200]);
    }

    public function desconectar(Request $request): JsonResponse
    {
        OperarComoCliente::usuarioReal($request)?->tokens()->delete();

        return response()->json(['msg' => 'Tokens Revoked']);
    }

    /**
     * El backend anterior confiaba en el id y el correo que mandaba el front.
     * Ahora se valida el token de Google y solo entra quien ya tiene cuenta.
     */
    public function google(Request $request): JsonResponse
    {
        $clienteGoogle = config('services.google.client_id');

        if (! is_string($clienteGoogle) || $clienteGoogle === '') {
            return response()->json(['msg' => 'El inicio de sesión con Google no está activo.'], 503);
        }

        $token = $request->input('idToken', $request->input('id_token', $request->input('credential')));

        if (! is_string($token) || $token === '') {
            return response()->json([
                'msg' => 'Error de validación',
                'errors' => ['idToken' => ['Falta el token de Google.']],
            ], 422);
        }

        try {
            $respuesta = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $token]);
        } catch (Throwable) {
            return response()->json(['msg' => 'No pudimos validar tu cuenta de Google. Intenta de nuevo.'], 503);
        }

        $datos = $respuesta->json();

        if (! $respuesta->ok() || ! is_array($datos)
            || ($datos['aud'] ?? null) !== $clienteGoogle
            || ! in_array($datos['email_verified'] ?? null, [true, 'true'], true)
            || ! is_string($datos['email'] ?? null) || ! is_string($datos['sub'] ?? null)) {
            return response()->json(['msg' => 'Credenciales Incorrectas'], 401);
        }

        $usuario = User::query()->where('google_id', $datos['sub'])->first()
            ?? User::query()->where('email', $datos['email'])->first();

        if (! $usuario instanceof User) {
            return response()->json([
                'msg' => 'No hay una cuenta con este correo. Regístrate primero y espera la aprobación.',
            ], 404);
        }

        if ($usuario->google_id === null) {
            $usuario->forceFill(['google_id' => $datos['sub']])->save();
        }

        if (! $usuario->puedeEntrarAlEcommerce() && ! $usuario->puedeOperarComoClientes()) {
            return response()->json(['msg' => self::DENEGADO], 403);
        }

        return $this->sesion($usuario);
    }

    private function sesion(User $usuario): JsonResponse
    {
        return response()->json([
            'msg' => 'Usuario Autenticado Correctamente',
            'token' => $usuario->createToken('API Token')->plainTextToken,
            'user' => UsuarioRecurso::make($usuario),
        ]);
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }

    private function guardarAvatar(?UploadedFile $archivo): ?string
    {
        if ($archivo === null) {
            return null;
        }

        $ruta = $archivo->store('avatares', 'public');

        return $ruta === false ? null : $ruta;
    }

    private function reemplazarAvatar(User $usuario, UploadedFile $archivo): void
    {
        $anterior = $usuario->avatar;
        $usuario->avatar = $this->guardarAvatar($archivo);

        if (is_string($anterior) && $anterior !== '' && ! Str::startsWith($anterior, ['http://', 'https://'])) {
            Storage::disk('public')->delete($anterior);
        }
    }

    /**
     * Quien puede aprobar clientes de esa sucursal: con clientes.editar y
     * alcance sobre la sucursal, o Administrador.
     */
    private function avisarAprobadores(User $cliente): void
    {
        $aprobadores = User::query()
            ->where('activo', true)
            ->where(fn ($q) => $q
                ->role(RolFijo::Administrador->value)
                ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', Modulo::Clientes->permiso(Accion::Editar)))
                ->orWhereHas('permissions', fn ($p) => $p->where('name', Modulo::Clientes->permiso(Accion::Editar))))
            ->with('roles')
            ->get()
            ->filter(fn (User $usuario) => $usuario->alcanzaSucursal($cliente->sucursal_id));

        try {
            Notification::send($aprobadores, new NuevoRegistroCliente($cliente));
        } catch (Throwable $error) {
            report($error);
        }
    }
}
