<?php

namespace App\Modules\Pedidos\Notificaciones;

use App\Modules\Pedidos\Pedido;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Al cliente: su pedido quedó registrado.
 */
final class PedidoRegistrado extends NotificacionConCorreo
{
    public function __construct(public readonly Pedido $pedido)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Recibimos tu pedido '.$this->pedido->folio)
            ->line('Tu pedido '.$this->pedido->folio.' quedó registrado por $'.number_format((float) $this->pedido->total, 2).'.')
            ->line('Te avisaremos cuando cambie su estado.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => 'Pedido registrado',
            'mensaje' => 'Tu pedido '.$this->pedido->folio.' fue registrado.',
            'pedido_id' => $this->pedido->id,
        ];
    }
}
