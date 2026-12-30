<?php

namespace App\Modules\Lealtad\Servicios;

use App\Models\User;
use App\Modules\Accion;
use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\Notificaciones\CanjeActualizado;
use App\Modules\Lealtad\Notificaciones\CanjeRecibido;
use App\Modules\Lealtad\Notificaciones\NuevoCanje;
use App\Modules\Modulo;
use App\Modules\Sistema\Acceso\Destinatarios;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Avisos de un canje, como en Luin: al equipo cuando se pide y al cliente en
 * cada paso. Un aviso que falla nunca detiene el canje.
 */
final class AvisosDeCanje
{
    public function pedido(Canje $canje): void
    {
        $this->avisar(fn () => Notification::send(
            Destinatarios::conPermiso(Modulo::Lealtad->permiso(Accion::Ver), $canje->sucursal_id)
                ->reject(fn (User $u) => $u->id === $canje->user_id),
            new NuevoCanje($canje),
        ));
        $this->avisar(fn () => $canje->user?->notify(new CanjeRecibido($canje)));
    }

    public function cambio(Canje $canje, ?User $quien, ?string $motivo): void
    {
        $this->avisar(fn () => $canje->user?->notify(
            new CanjeActualizado($canje, $canje->estado, $motivo, conCorreo: $quien?->id !== $canje->user_id),
        ));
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
