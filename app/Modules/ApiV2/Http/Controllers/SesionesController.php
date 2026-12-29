<?php

namespace App\Modules\ApiV2\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiV2\Formato;
use App\Modules\ApiV2\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

final class SesionesController extends Controller
{
    public function crear(Request $request, Formato $formato): JsonResponse
    {
        $datos = $request->validate([
            'correo' => ['required', 'string', 'max:255'],
            'contrasena' => ['required', 'string', 'max:255'],
            'dispositivo' => ['required', 'string', 'max:100'],
        ]);

        $clave = 'api-v2-sesion:'.Str::lower($datos['correo']).'|'.$request->ip();
        $intentos = max(1, (int) config('farmadev.api_legado.intentos_ingreso', 5));

        if (RateLimiter::tooManyAttempts($clave, $intentos)) {
            $segundos = RateLimiter::availableIn($clave);

            return tap(
                Problema::respuesta(429, 'demasiados-intentos', "Demasiados intentos. Intenta de nuevo en {$segundos} segundos."),
                fn (JsonResponse $r) => $r->headers->set('Retry-After', (string) $segundos),
            );
        }

        $usuario = User::query()->where('email', $datos['correo'])->first();

        if (! $usuario instanceof User || ! Hash::check($datos['contrasena'], $usuario->password)) {
            RateLimiter::hit($clave);

            return Problema::respuesta(401, 'credenciales-incorrectas', 'El correo o la contraseña no son correctos.');
        }

        RateLimiter::clear($clave);

        if (! $usuario->puedeEntrarAlEcommerce() && ! $usuario->puedeOperarComoClientes()) {
            return Problema::respuesta(403, 'acceso-denegado', $usuario->esCliente()
                ? 'Tu registro sigue en revisión o tu cuenta está suspendida. Contacta a tu sucursal.'
                : 'Tu cuenta no tiene acceso a la tienda.');
        }

        $minutos = config('sanctum.expiration');
        $vence = is_numeric($minutos) ? now()->addMinutes((int) $minutos) : null;
        $token = $usuario->createToken($datos['dispositivo'], ['*'], $vence);

        return response()->json([
            'token' => $token->plainTextToken,
            'vence_en' => $vence?->toIso8601String(),
            'usuario' => $formato->usuario($usuario),
        ], 201);
    }

    public function cerrar(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    public function yo(Request $request, Formato $formato): JsonResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return response()->json($formato->usuario($usuario));
    }
}
