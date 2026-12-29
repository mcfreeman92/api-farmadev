<?php

namespace App\Modules\Sistema\Http\Middleware;

use App\Modules\Modulo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las rutas de un módulo apagado en esta instalación no existen (404).
 */
final class ModuloActivo
{
    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        abort_unless(Modulo::from($modulo)->activo(), 404);

        return $next($request);
    }
}
