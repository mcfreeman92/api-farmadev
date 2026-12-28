<?php

namespace App\Modules\Clientes\Notificaciones;

use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Al cliente: dejó productos en su carrito.
 */
final class CarritoPendiente extends NotificacionConCorreo
{
    public function __construct(public readonly int $piezas)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tus productos te esperan')
            ->line($this->mensaje())
            ->line('Entra a la tienda para terminar tu pedido.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['titulo' => 'Tu carrito te espera', 'mensaje' => $this->mensaje()];
    }

    private function mensaje(): string
    {
        return 'Dejaste '.$this->piezas.' '.($this->piezas === 1 ? 'pieza' : 'piezas').' en tu carrito.';
    }
}
