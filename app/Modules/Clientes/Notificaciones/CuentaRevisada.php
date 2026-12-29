<?php

namespace App\Modules\Clientes\Notificaciones;

use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Al cliente: su registro fue aprobado o rechazado.
 */
final class CuentaRevisada extends NotificacionConCorreo
{
    public function __construct(public readonly bool $aprobada, public readonly ?string $motivo = null)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $correo = (new MailMessage)->subject($this->aprobada ? 'Tu cuenta fue aprobada' : 'Tu registro no fue aprobado');

        if ($this->aprobada) {
            return $correo->line('Tu cuenta ya está activa. Ya puedes entrar a la tienda y hacer pedidos.');
        }

        $correo->line('Revisamos tu registro y por ahora no pudimos aprobarlo.');

        if ($this->motivo !== null && $this->motivo !== '') {
            $correo->line('Motivo: '.$this->motivo);
        }

        return $correo->line('Si crees que es un error, comunícate con tu sucursal.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => $this->aprobada ? 'Cuenta aprobada' : 'Registro no aprobado',
            'mensaje' => $this->aprobada ? 'Ya puedes hacer pedidos en la tienda.' : 'Tu registro no fue aprobado. Comunícate con tu sucursal.',
        ];
    }
}
