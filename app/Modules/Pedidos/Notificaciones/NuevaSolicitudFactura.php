<?php

namespace App\Modules\Pedidos\Notificaciones;

use App\Modules\Pedidos\Pedido;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * A quien factura en la sucursal: hay un pedido por facturar.
 */
final class NuevaSolicitudFactura extends NotificacionConCorreo
{
    public function __construct(public readonly Pedido $pedido)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Factura por emitir: '.$this->pedido->folio)
            ->line($this->mensaje())
            ->action('Abrir el panel', url('/facturacion'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['titulo' => 'Factura por emitir', 'mensaje' => $this->mensaje(), 'pedido_id' => $this->pedido->id, 'enlace' => '/facturacion'];
    }

    private function mensaje(): string
    {
        return 'El pedido '.$this->pedido->folio.' necesita factura.';
    }
}
