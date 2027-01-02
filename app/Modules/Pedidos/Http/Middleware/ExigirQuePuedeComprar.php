<?php

namespace App\Modules\Pedidos\Http\Middleware;

use App\Models\User;
use App\Modules\ApiLegado\Http\Middleware\OperarComoCliente;
use App\Modules\ApiV2\Problema;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Corta, antes de tocar nada, las rutas que arman, crean o pagan un pedido
 * (y los canjes de puntos) para cuentas de solo consulta. Las clases que
 * crean pedidos y canjes lo revisan otra vez, por si una ruta nueva olvida
 * este filtro.
 */
final class ExigirQuePuedeComprar
{
    public const MENSAJE = 'Tu cuenta es de consulta: puede ver la tienda, pero no hacer pedidos.';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        $real = OperarComoCliente::usuarioReal($request);

        if ((! $usuario instanceof User || $usuario->puedeComprar()) && ($real === null || $real->puedeComprar())) {
            return $next($request);
        }

        return $request->is('api/v2/*')
            ? Problema::respuesta(403, 'solo-consulta', self::MENSAJE)
            : response()->json(['msg' => self::MENSAJE, 'code' => 'solo-consulta'], 403);
    }
}
