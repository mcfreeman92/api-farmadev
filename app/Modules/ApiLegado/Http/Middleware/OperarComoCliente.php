<?php

namespace App\Modules\ApiLegado\Http\Middleware;

use App\Models\User;
use App\Modules\ApiV2\Problema;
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

    private const SIN_SUPLANTAR = ['api/desconectar', 'api/vendedor/clientes', 'api/v2/sesiones', 'api/v2/clientes-asignados'];

    private const SIN_CLIENTE_ELEGIDO = ['api/perfil', 'api/user', 'api/desconectar', 'api/vendedor/clientes', 'api/v2/yo', 'api/v2/sesiones', 'api/v2/clientes-asignados'];

    /** Cosas de la cuenta del cliente que el vendedor no toca. */
    private const BLOQUEADAS_OPERANDO = [
        'api/apicambiar-pass', 'api/cambiar-pass', 'api/editarperfil', 'api/subir-avatar',
        'api/change-noti-read/*', 'api/noti-read-all', 'api/noti-delete-all',
    ];

    /** Códigos de la API v2 para cada rechazo. */
    private const CODIGOS_V2 = [428 => 'cliente-requerido', 403 => 'acceso-denegado'];

    /** Se pueden ver, pero avisos y puntos los mueve solo el cliente. */
    private const SOLO_LECTURA_OPERANDO = ['api/notifications/*', 'api/notifications-all/*', 'api/lealtad/canjes', 'api/lealtad/canjes/*'];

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
                    : $this->rechazar($request, 428, 'Selecciona el cliente con el que vas a operar.', ['code' => 'CLIENTE_REQUERIDO']);
            }

            return $this->rechazar($request, 403, 'El acceso ha sido denegado. Contacte al administrador.');
        }

        if (! $real->puedeOperarComoClientes()) {
            return $this->rechazar($request, 403, 'No autorizado para operar como otro usuario.');
        }

        if ($request->is(...self::SIN_SUPLANTAR)) {
            return $next($request);
        }

        $cliente = ctype_digit($id) ? User::query()->find((int) $id) : null;

        if (! $cliente instanceof User || ! $real->puedeOperarComo($cliente)) {
            return $this->rechazar($request, 403, 'Ese cliente no está asignado a tu cuenta.');
        }

        if ($request->is(...self::BLOQUEADAS_OPERANDO)
            || ($request->is(...self::SOLO_LECTURA_OPERANDO) && ! $request->isMethod('GET'))) {
            return $this->rechazar($request, 403, 'Esta acción no está disponible mientras operas como un cliente.');
        }

        $request->attributes->set('usuario_real', $real);
        auth()->setUser($cliente);
        $request->setUserResolver(fn () => $cliente);

        $respuesta = $next($request);

        // Auditoría: quién hizo qué a nombre de quién (no se anotan lecturas ni avisos de actividad).
        if (! $request->isMethodSafe() && ! $request->is('api/actividad', 'api/v2/actividad')) {
            activity('operar_como_cliente')
                ->causedBy($real)
                ->performedOn($cliente)
                ->withProperties(['metodo' => $request->method(), 'ruta' => '/'.$request->path(), 'estado' => $respuesta->getStatusCode()])
                ->log('Operó como cliente');
        }

        return $respuesta;
    }

    /**
     * @param  array<string, string>  $extraLegado
     */
    private function rechazar(Request $request, int $estado, string $mensaje, array $extraLegado = []): Response
    {
        if ($request->is('api/v2/*')) {
            return Problema::respuesta($estado, self::CODIGOS_V2[$estado], $mensaje);
        }

        return response()->json(['msg' => $mensaje, ...$extraLegado], $estado);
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
