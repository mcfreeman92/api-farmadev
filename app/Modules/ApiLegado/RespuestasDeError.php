<?php

namespace App\Modules\ApiLegado;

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
 * Errores de la API legado con la forma de antes ({msg, errors}), sin
 * mostrar detalles internos. El 401 queda como lo da Laravel
 * ({"message": "Unauthenticated."}), igual que en los backends anteriores.
 */
final class RespuestasDeError
{
    public static function registrar(Exceptions $exceptions): void
    {
        $exceptions->render(function (ValidationException $error, Request $request): ?JsonResponse {
            if (! self::aplica($request)) {
                return null;
            }

            return response()->json([
                'msg' => 'Error de validación',
                'message' => $error->getMessage(),
                'errors' => $error->errors(),
            ], $error->status);
        });

        $exceptions->render(function (Throwable $error, Request $request): ?JsonResponse {
            if (! self::aplica($request) || $error instanceof ValidationException
                || $error instanceof AuthenticationException) {
                return null;
            }

            if ($error instanceof ModelNotFoundException || $error instanceof NotFoundHttpException) {
                return response()->json(['msg' => 'No se encontró lo que buscas.'], 404);
            }

            if ($error instanceof HttpExceptionInterface) {
                $estado = $error->getStatusCode();
                $mensaje = $error->getMessage() !== '' ? $error->getMessage() : match ($estado) {
                    403 => 'No autorizado.',
                    405 => 'Método no permitido.',
                    429 => 'Demasiadas peticiones. Intenta de nuevo en un momento.',
                    default => 'No se pudo completar la petición.',
                };

                return response()->json(['msg' => $mensaje], $estado, $error->getHeaders());
            }

            if (config('app.debug')) {
                return null;
            }

            return response()->json(['msg' => 'Ha ocurrido un error. Intenta de nuevo.'], 500);
        });
    }

    private static function aplica(Request $request): bool
    {
        return $request->is('api/*') && ! $request->is('api/v2/*');
    }
}
