<?php

namespace App\Modules\Pagos;

use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Eventos\PagoRevertido;
use App\Modules\Pedidos\Eventos\PedidoPagado;
use App\Modules\Pedidos\Pedido;
use Illuminate\Support\Facades\DB;

/**
 * Único camino para cambiar el estado de pago de un pedido desde una
 * pasarela. Guarda el intento (una sola vez por referencia) y solo marca el
 * pedido como pagado si el monto aprobado cubre el total.
 */
final class RegistrarPago
{
    /**
     * @param  array<string, mixed>  $respuesta
     */
    public function __invoke(
        Pedido $pedido,
        Pasarela $pasarela,
        ?string $referencia,
        EstadoTransaccion $estado,
        float $monto,
        array $respuesta = [],
    ): Pago {
        $pagado = false;
        $revertido = null;

        $pago = DB::transaction(function () use ($pedido, $pasarela, $referencia, $estado, $monto, $respuesta, &$pagado, &$revertido) {
            $pedido = Pedido::query()->with('estadoPago')->lockForUpdate()->findOrFail($pedido->id);

            $pago = $referencia === null
                ? new Pago(['pedido_id' => $pedido->id, 'pasarela' => $pasarela])
                : Pago::query()->lockForUpdate()->firstOrNew(['pasarela' => $pasarela, 'referencia_externa' => $referencia], ['pedido_id' => $pedido->id]);

            if ($pago->exists && $pago->pedido_id !== $pedido->id) {
                throw new ErrorDePasarela('Ese pago pertenece a otro pedido.', 'pago-ajeno');
            }

            if (! $pago->exists || $this->avanza($pago->estado, $estado)) {
                $pago->fill(['estado' => $estado, 'monto' => $monto, 'moneda' => 'MXN', 'respuesta' => $this->limpiar($respuesta)])->save();
            }

            $actual = $pedido->estadoPago->clave ?? EstadoPago::PENDIENTE;

            if ($pago->estado === EstadoTransaccion::Aprobado && $actual !== EstadoPago::PAGADO
                && round($monto, 2) >= round((float) $pedido->total, 2)) {
                $this->cambiarEstado($pedido, EstadoPago::PAGADO);
                $pagado = true;
            } elseif ($pago->estado === EstadoTransaccion::Rechazado && $actual === EstadoPago::PENDIENTE) {
                $this->cambiarEstado($pedido, 'rechazado');
                $revertido = false;
            } elseif ($pago->estado === EstadoTransaccion::Reembolsado && $actual === EstadoPago::PAGADO) {
                $this->cambiarEstado($pedido, 'reembolsado');
                $revertido = true;
            }

            return $pago;
        });

        if ($pagado) {
            PedidoPagado::dispatch($pedido->fresh() ?? $pedido);
        }

        if ($revertido !== null) {
            PagoRevertido::dispatch($pedido->fresh() ?? $pedido, $revertido);
        }

        return $pago;
    }

    /**
     * Un aviso viejo no regresa un pago aprobado a pendiente.
     */
    private function avanza(EstadoTransaccion $antes, EstadoTransaccion $despues): bool
    {
        return match ($antes) {
            EstadoTransaccion::Pendiente => true,
            EstadoTransaccion::Aprobado => $despues === EstadoTransaccion::Reembolsado,
            EstadoTransaccion::Rechazado => $despues === EstadoTransaccion::Aprobado,
            EstadoTransaccion::Reembolsado => false,
        };
    }

    private function cambiarEstado(Pedido $pedido, string $clave): void
    {
        $estado = EstadoPago::query()->where('clave', $clave)->value('id');

        if ($estado !== null) {
            $pedido->forceFill(['estado_pago_id' => $estado])->save();
        }
    }

    /**
     * Nunca guarda datos de tarjeta, aunque la pasarela los devuelva.
     *
     * @param  array<string, mixed>  $respuesta
     * @return array<string, mixed>
     */
    private function limpiar(array $respuesta): array
    {
        foreach (['card', 'tarjeta', 'payment_source', 'payer'] as $clave) {
            unset($respuesta[$clave]);
        }

        return $respuesta;
    }
}
