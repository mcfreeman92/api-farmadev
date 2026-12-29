<?php

namespace App\Modules\ApiLegado\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceso a la API del ecommerce y vendedor que compra a nombre de un cliente.
 *
 * Sin la cabecera X-Operar-Como, la petición es del propio usuario, que debe
 * poder entrar al ecommerce. Con la cabecera, quien la manda debe poder
 * operar como clientes y el cliente debe ser suyo (regla 13); desde ahí, la
 * petición corre como ese cliente. Mismas respuestas que el backend anterior.
 */
final class OperarComoCliente
{
    public const CABECERA = 'X-Operar-Como';

    private const SIN_SUPLANTAR = ['api/desconectar', 'api/vendedor/clientes'];

    private const SIN_CLIENTE_ELEGIDO = ['api/perfil', 'api/user', 'api/desconectar', 'api/vendedor/clientes'];

    /** Cosas de la cuenta del cliente que el vendedor no toca. */
    private const BLOQUEADAS_OPERANDO = [
        'api/apicambiar-pass', 'api/cambiar-pass', 'api/editarperfil', 'api/subir-avatar',
        'api/change-noti-read/*', 'api/noti-read-all', 'api/noti-delete-all',
    ];

    private const SOLO_LECTURA_OPERANDO = ['api/notifications/*', 'api/notifications-all/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $real = $request->user();

        if (! $real instanceof User) {
            return $next($request);
        }

        $id = $request->header(self::CABECERA);

        if ($id === null || $id === '') {
            if ($real->puedeEntrarAlEcommerce()) {
                return $next($request);
            }

            if ($real->puedeOperarComoClientes()) {
                return $request->is(...self::SIN_CLIENTE_ELEGIDO)
                    ? $next($request)
                    : response()->json([
                        'msg' => 'Selecciona el cliente con el que vas a operar.',
                        'code' => 'CLIENTE_REQUERIDO',
                    ], 428);
            }

            return response()->json(['msg' => 'El acceso ha sido denegado. Contacte al administrador.'], 403);
        }

        if (! $real->puedeOperarComoClientes()) {
            return response()->json(['msg' => 'No autorizado para operar como otro usuario.'], 403);
        }

        if ($request->is(...self::SIN_SUPLANTAR)) {
            return $next($request);
        }

        $cliente = ctype_digit($id) ? User::query()->find((int) $id) : null;

        if (! $cliente instanceof User || ! $real->puedeOperarComo($cliente)) {
            return response()->json(['msg' => 'Ese cliente no está asignado a tu cuenta.'], 403);
        }

        if ($request->is(...self::BLOQUEADAS_OPERANDO)
            || ($request->is(...self::SOLO_LECTURA_OPERANDO) && ! $request->isMethod('GET'))) {
            return response()->json(['msg' => 'Esta acción no está disponible mientras operas como un cliente.'], 403);
        }

        $request->attributes->set('usuario_real', $real);
        auth()->setUser($cliente);
        $request->setUserResolver(fn () => $cliente);

        $respuesta = $next($request);

        // Auditoría: quién hizo qué a nombre de quién (las lecturas no se anotan).
        if (! $request->isMethodSafe()) {
            activity('operar_como_cliente')
                ->causedBy($real)
                ->performedOn($cliente)
                ->withProperties(['metodo' => $request->method(), 'ruta' => '/'.$request->path(), 'estado' => $respuesta->getStatusCode()])
                ->log('Operó como cliente');
        }

        return $respuesta;
    }

    /**
     * Quien hizo la petición, aunque esté operando como un cliente.
     */
    public static function usuarioReal(Request $request): ?User
    {
        $real = $request->attributes->get('usuario_real');

        return $real instanceof User ? $real : ($request->user() instanceof User ? $request->user() : null);
    }
}
