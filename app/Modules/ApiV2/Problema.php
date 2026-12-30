<?php

namespace App\Modules\ApiV2;

use App\Modules\Pedidos\Crear\ErrorDePedido;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Errores de /api/v2 y /api/integracion como application/problem+json (RFC 9457) con un
 * `codigo` estable para el front.
 */
final class Problema
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public static function respuesta(int $estado, string $codigo, string $titulo, ?string $detalle = null, array $extra = []): JsonResponse
    {
        return response()->json(array_filter([
            'type' => 'about:blank',
            'title' => $titulo,
            'status' => $estado,
            'detail' => $detalle,
            'codigo' => $codigo,
            ...$extra,
        ], fn ($valor) => $valor !== null), $estado, ['Content-Type' => 'application/problem+json']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function dePedido(ErrorDePedido $error): array
    {
        return [
            'title' => $error->getMessage(),
            'status' => 422,
            'codigo' => $error->codigo,
            ...($error->detalles === [] ? [] : ['detalles' => $error->detalles]),
        ];
    }

    public static function respuestaDePedido(ErrorDePedido $error): JsonResponse
    {
        return self::respuesta(422, $error->codigo, $error->getMessage(), extra: $error->detalles === [] ? [] : ['detalles' => $error->detalles]);
    }

    public static function registrar(Exceptions $exceptions): void
    {
        $exceptions->render(function (Throwable $error, Request $request): ?JsonResponse {
            if (! $request->is('api/v2/*', 'api/integracion/*')) {
                return null;
            }

            return match (true) {
                $error instanceof ValidationException => self::respuesta(
                    $error->status, 'datos-invalidos', 'Revisa los datos enviados.', extra: ['errores' => $error->errors()],
                ),
                $error instanceof ErrorDePedido => self::respuestaDePedido($error),
                $error instanceof AuthenticationException => self::respuesta(401, 'no-autenticado', 'Inicia sesión para continuar.'),
                $error instanceof ModelNotFoundException, $error instanceof NotFoundHttpException => self::respuesta(404, 'no-encontrado', 'No se encontró lo que buscas.'),
                $error instanceof HttpExceptionInterface => self::http($error),
                config('app.debug') => null,
                default => self::respuesta(500, 'error-interno', 'Ocurrió un error. Intenta de nuevo.'),
            };
        });
    }

    private static function http(HttpExceptionInterface $error): JsonResponse
    {
        $estado = $error->getStatusCode();
        [$codigo, $titulo] = match ($estado) {
            403 => ['prohibido', 'No tienes permiso para esto.'],
            405 => ['metodo-no-permitido', 'Método no permitido.'],
            409 => ['conflicto', 'La petición choca con el estado actual.'],
            429 => ['demasiadas-peticiones', 'Demasiadas peticiones. Intenta de nuevo en un momento.'],
            default => ['error', 'No se pudo completar la petición.'],
        };

        $respuesta = self::respuesta($estado, $codigo, $error->getMessage() !== '' ? $error->getMessage() : $titulo);
        $respuesta->headers->add($error->getHeaders());

        return $respuesta;
    }
}
