<?php

namespace App\Modules\Pedidos\Eventos;

use App\Modules\Accion;
use App\Modules\Lealtad\Servicios\Acumulacion;
use App\Modules\Lealtad\TipoMovimiento;
use App\Modules\Modulo;
use App\Modules\Pedidos\Facturacion;
use App\Modules\Pedidos\Notificaciones\NuevoPedido;
use App\Modules\Pedidos\Notificaciones\PagoConfirmado;
use App\Modules\Pedidos\Notificaciones\PedidoRegistrado;
use App\Modules\Pedidos\TipoComprobante;
use App\Modules\Sistema\Acceso\Destinatarios;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Lo que pasa cuando un pedido se crea, se paga o pierde su pago: avisos y
 * puntos de lealtad, y la solicitud de factura al pagarse. Un aviso que falla nunca deshace el pedido.
 */
final class AlCambiarPedido
{
    public function __construct(private readonly Acumulacion $lealtad, private readonly Facturacion $facturacion) {}

    public function creado(PedidoCreado $evento): void
    {
        $pedido = $evento->pedido;
        $this->lealtad->registrarPedido($pedido);

        $this->avisar(function () use ($pedido) {
            $pedido->loadMissing('user.cliente');
            $pedido->user?->notify(new PedidoRegistrado($pedido));
            Notification::send(
                Destinatarios::conPermiso(Modulo::Pedidos->permiso(Accion::Ver), $pedido->sucursal_id, $pedido->user),
                new NuevoPedido($pedido),
            );
        });
    }

    public function pagado(PedidoPagado $evento): void
    {
        $pedido = $evento->pedido;
        $this->lealtad->registrarPedido($pedido);
        $this->lealtad->acreditarPedido($pedido);

        if ($pedido->tipo_comprobante === TipoComprobante::Factura) {
            $this->avisar(fn () => $this->facturacion->solicitar($pedido));
        }

        $this->avisar(function () use ($pedido) {
            $pedido->loadMissing('user');
            $pedido->user?->notify(new PagoConfirmado($pedido));
        });
    }

    public function revertido(PagoRevertido $evento): void
    {
        $this->lealtad->cancelarPedido(
            $evento->pedido,
            $evento->reembolso ? TipoMovimiento::ReversoDevolucion : TipoMovimiento::ReversoCancelacion,
        );
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $eventos): array
    {
        return [
            PedidoCreado::class => 'creado',
            PedidoPagado::class => 'pagado',
            PagoRevertido::class => 'revertido',
        ];
    }

    private function avisar(callable $aviso): void
    {
        try {
            $aviso();
        } catch (Throwable $error) {
            report($error);
        }
    }
}
