<?php

namespace App\Modules\Pedidos\Notificaciones;

use App\Modules\Pedidos\Pedido;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * A quien atiende pedidos en la sucursal: llegó uno nuevo.
 */
final class NuevoPedido extends NotificacionConCorreo
{
    public function __construct(public readonly Pedido $pedido)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->pedido->loadMissing('user');

        return (new MailMessage)
            ->subject('Nuevo pedido '.$this->pedido->folio)
            ->line($this->mensaje())
            ->action('Abrir el panel', url('/'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => 'Nuevo pedido',
            'mensaje' => $this->mensaje(),
            'pedido_id' => $this->pedido->id,
        ];
    }

    private function mensaje(): string
    {
        $this->pedido->loadMissing('user');

        return 'Pedido '.$this->pedido->folio.' de '.($this->pedido->user->name ?? 'un cliente')
            .' por $'.number_format((float) $this->pedido->total, 2).'.';
    }
}
