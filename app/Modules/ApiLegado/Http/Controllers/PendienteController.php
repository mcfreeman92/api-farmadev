<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Rutas del contrato anterior que dependen de los módulos de pedidos y
 * pagos (fase 4): crear y cancelar pedidos, PDF, catálogo PDF, PayPal y
 * OpenPay. Responden 501 hasta entonces para que el front lo muestre.
 */
final class PendienteController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'msg' => 'Esta función todavía no está disponible.',
            'code' => 'no-disponible',
        ], 501);
    }
}
