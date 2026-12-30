<?php

namespace App\Modules\Integraciones\Api;

use App\Modules\ApiV2\Problema;
use App\Modules\Modulo;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autenticación propia de /api/integracion: solo entran las llaves creadas en
 * el panel. Un token de cliente o de vendedor no sirve aquí, ni una llave en
 * las otras API.
 */
final class AutenticarLlave
{
    private const FALLOS_POR_MINUTO = 20;

    private const PETICIONES_POR_MINUTO = 300;

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Modulo::Integraciones->activo(), 404);

        $fallos = 'integracion-fallos:'.$request->ip();

        if (RateLimiter::tooManyAttempts($fallos, self::FALLOS_POR_MINUTO)) {
            return $this->despacio($fallos);
        }

        $llave = LlaveIntegracion::buscar((string) $request->bearerToken());

        if ($llave === null) {
            RateLimiter::hit($fallos);

            return Problema::respuesta(401, 'llave-invalida', 'La llave no existe, venció o fue revocada.');
        }

        if (! $llave->admiteIp((string) $request->ip())) {
            RateLimiter::hit($fallos);

            return Problema::respuesta(403, 'ip-no-permitida', 'Esta llave no se puede usar desde esta dirección.');
        }

        $uso = 'integracion:'.$llave->id;

        if (RateLimiter::tooManyAttempts($uso, self::PETICIONES_POR_MINUTO)) {
            return $this->despacio($uso);
        }

        RateLimiter::hit($uso);

        if ($llave->usada_en === null || $llave->usada_en->lt(now()->subMinute())) {
            $llave->update(['usada_en' => now(), 'ultima_ip' => $request->ip()]);
        }

        $request->attributes->set('llave', $llave);

        return $next($request);
    }

    private function despacio(string $clave): Response
    {
        $respuesta = Problema::respuesta(429, 'demasiadas-peticiones', 'Demasiadas peticiones. Intenta de nuevo en un momento.');
        $respuesta->headers->set('Retry-After', (string) RateLimiter::availableIn($clave));

        return $respuesta;
    }
}
