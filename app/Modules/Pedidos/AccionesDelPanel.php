<?php

namespace App\Modules\Pedidos;

use App\Models\User;
use App\Modules\Pagos\EstadoTransaccion;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\RegistrarPago;
use App\Modules\Pedidos\Eventos\PagoRevertido;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Lo que el personal puede hacer con un pedido desde el panel. El estado de
 * pago solo cambia aquí o por la pasarela (regla 10).
 */
final class AccionesDelPanel
{
    public function __construct(private readonly RegistrarPago $registrar) {}

    public function cambiarEnvio(Pedido $pedido, EstadoEnvio $estado): void
    {
        // El modelo deja el cambio en la auditoría.
        $pedido->forceFill(['estado_envio_id' => $estado->id])->save();
    }

    /**
     * Pago recibido fuera de una pasarela en línea (transferencia o depósito
     * que el personal confirmó en el banco).
     */
    public function confirmarPago(Pedido $pedido, string $referencia, User $quien): void
    {
        ($this->registrar)($pedido, Pasarela::Transferencia, 'panel:'.$referencia, EstadoTransaccion::Aprobado, (float) $pedido->total, [
            'confirmado_por' => $quien->id,
        ]);

        activity('pedidos')->causedBy($quien)->performedOn($pedido)
            ->withProperties(['referencia' => $referencia])
            ->log('Confirmó el pago');
    }

    /**
     * Cancela un pedido que no está pagado. Un pedido pagado se reembolsa en
     * la pasarela, que avisa por su webhook.
     */
    public function cancelar(Pedido $pedido, string $motivo, User $quien): void
    {
        DB::transaction(function () use ($pedido, $motivo, $quien) {
            $pedido = Pedido::query()->with('estadoPago')->lockForUpdate()->findOrFail($pedido->id);

            if (in_array($pedido->estadoPago->clave ?? null, [EstadoPago::PAGADO, 'reembolsado', 'cancelado'], true)) {
                throw new RuntimeException('Solo se cancelan pedidos que no están pagados.');
            }

            $pedido->forceFill([
                'estado_pago_id' => EstadoPago::query()->where('clave', 'cancelado')->value('id'),
                'estado_envio_id' => EstadoEnvio::query()->where('clave', 'cancelado')->value('id'),
            ])->save();

            activity('pedidos')->causedBy($quien)->performedOn($pedido)
                ->withProperties(['motivo' => $motivo])
                ->log('Canceló el pedido');
        });

        PagoRevertido::dispatch($pedido->fresh() ?? $pedido, false);
    }
}
