<?php

namespace App\Support;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Base de las notificaciones que mandan correo: van en cola, se mandan al
 * terminar la transacción. Su envío y sus fallos quedan en el control de
 * correos (App\Modules\Sistema\Correos\ControlDeCorreos).
 */
abstract class NotificacionConCorreo extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct()
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }
}
