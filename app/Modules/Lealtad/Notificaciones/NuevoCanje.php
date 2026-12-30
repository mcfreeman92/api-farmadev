<?php

namespace App\Modules\Lealtad\Notificaciones;

use App\Modules\Lealtad\Canje;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * A quien atiende canjes en la sucursal: un cliente pidió un premio.
 */
final class NuevoCanje extends NotificacionConCorreo
{
    public function __construct(public readonly Canje $canje)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Nuevo canje de Lealtad '.$this->canje->folio)
            ->line($this->mensaje())
            ->action('Ver el canje en el panel', route('lealtad.canjes.ver', $this->canje->id));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['titulo' => 'Nuevo canje '.$this->canje->folio, 'mensaje' => $this->mensaje(), 'enlace' => '/lealtad/canjes/'.$this->canje->id];
    }

    private function mensaje(): string
    {
        $this->canje->loadMissing(['premio', 'bolsa', 'user.cliente', 'sucursal']);
        $cliente = $this->canje->user->cliente->nombre_farmacia ?? $this->canje->user->name ?? 'Un cliente';
        $sucursal = $this->canje->sucursal === null ? '' : ' ('.$this->canje->sucursal->nombre.')';

        return "{$cliente}{$sucursal} solicitó \"{$this->canje->premio->nombre}\" por ".number_format($this->canje->puntos).' pts de '.$this->canje->bolsa->nombre.'.';
    }
}
