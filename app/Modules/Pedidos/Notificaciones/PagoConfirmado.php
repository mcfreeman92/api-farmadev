<?php

namespace App\Modules\Pedidos\Notificaciones;

use App\Modules\Pedidos\Pedido;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Al cliente: se confirmó el pago de su pedido.
 */
final class PagoConfirmado extends NotificacionConCorreo
{
    public function __construct(public readonly Pedido $pedido)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pago confirmado del pedido '.$this->pedido->folio)
            ->line('Recibimos el pago de tu pedido '.$this->pedido->folio.'. Gracias por tu compra.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => 'Pago confirmado',
            'mensaje' => 'Recibimos el pago de tu pedido '.$this->pedido->folio.'.',
            'pedido_id' => $this->pedido->id,
        ];
    }
}
