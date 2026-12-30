<?php

namespace App\Modules\Lealtad\Notificaciones;

use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Al cliente, por correo: qué canjeó, cuántos puntos se apartaron y qué sigue.
 */
final class CanjeRecibido extends NotificacionConCorreo
{
    public function __construct(public readonly Canje $canje)
    {
        parent::__construct();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->canje->loadMissing(['premio', 'bolsa', 'user']);
        $saldo = app(Monedero::class)->disponible($this->canje->user_id, $this->canje->bolsa_id);
        $correo = (new MailMessage)
            ->subject('Recibimos tu canje '.$this->canje->folio)
            ->greeting('Hola '.$this->canje->user->name)
            ->line('Recibimos tu solicitud de canje: '.$this->canje->premio->nombre.'.')
            ->line('Puntos utilizados: '.number_format($this->canje->puntos).' de '.$this->canje->bolsa->nombre.'. Tu saldo disponible en esa bolsa es de '.number_format($saldo).' pts.');

        if (filled($this->canje->premio->entrega)) {
            $correo->line('Entrega: '.$this->canje->premio->entrega);
        }

        return $correo->line('Tus puntos ya quedaron apartados. Mientras el canje no se apruebe puedes cancelarlo desde Mi Lealtad y tus puntos regresan.');
    }
}
