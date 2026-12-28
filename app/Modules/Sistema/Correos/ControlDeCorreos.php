<?php

namespace App\Modules\Sistema\Correos;

use App\Models\User;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Control de envíos de correo (como Luin): registra cada correo de una
 * notificación y deja de mandar a una dirección después de varios fallos
 * seguidos, hasta que alguien la reactive en el panel.
 */
final class ControlDeCorreos
{
    public const FALLOS_PARA_SUSPENDER = 3;

    public function suprimido(string $correo): bool
    {
        $supresion = CorreoSupresion::query()->where('correo', mb_strtolower($correo))->first();

        return $supresion instanceof CorreoSupresion
            && $supresion->suspendido_en !== null
            && ($supresion->reactivado_en === null || $supresion->reactivado_en->lt($supresion->suspendido_en));
    }

    /**
     * Antes de mandar: cancela el correo si la dirección está suspendida.
     */
    public function alEnviar(NotificationSending $evento): bool
    {
        $correo = $this->correo($evento->notifiable, $evento->notification);

        if ($evento->channel !== 'mail' || $correo === null || ! $this->suprimido($correo)) {
            return true;
        }

        $this->registrar($evento->notifiable, $evento->notification, $correo, 'suprimido');

        return false;
    }

    public function alEnviarse(NotificationSent $evento): void
    {
        $correo = $this->correo($evento->notifiable, $evento->notification);

        if ($evento->channel !== 'mail' || $correo === null) {
            return;
        }

        $this->registrar($evento->notifiable, $evento->notification, $correo, 'enviado');
        CorreoSupresion::query()->where('correo', mb_strtolower($correo))->update(['fallos_seguidos' => 0]);
    }

    /**
     * Un trabajo de la cola falló: si era el correo de una notificación,
     * cuenta el fallo de cada destinatario.
     */
    public function alFallarTrabajo(JobFailed $evento): void
    {
        $comando = $evento->job->payload()['data']['command'] ?? null;

        if (! is_string($comando) || ! str_contains($comando, 'SendQueuedNotifications')) {
            return;
        }

        try {
            $trabajo = unserialize($comando);
        } catch (Throwable) {
            return;
        }

        if (! $trabajo instanceof SendQueuedNotifications || ! in_array('mail', (array) $trabajo->channels, true)) {
            return;
        }

        foreach ($trabajo->notifiables as $notifiable) {
            $this->alFallar($notifiable, $trabajo->notification, $evento->exception);
        }
    }

    public function alFallar(object $notifiable, Notification $notificacion, Throwable $error): void
    {
        $correo = $this->correo($notifiable, $notificacion);

        if ($correo === null) {
            return;
        }

        $this->registrar($notifiable, $notificacion, $correo, 'fallido', $error);

        $supresion = CorreoSupresion::query()->firstOrCreate(['correo' => mb_strtolower($correo)]);
        $supresion->fallos_seguidos++;
        $supresion->ultimo_error = mb_substr($error->getMessage(), 0, 1000);
        $supresion->ultimo_fallo_en = Carbon::now();

        if ($supresion->fallos_seguidos >= self::FALLOS_PARA_SUSPENDER && $supresion->suspendido_en === null) {
            $supresion->suspendido_en = Carbon::now();
            $supresion->motivo = 'Falló '.self::FALLOS_PARA_SUSPENDER.' veces seguidas.';
        }

        $supresion->save();
    }

    private function registrar(object $notifiable, Notification $notificacion, string $correo, string $estado, ?Throwable $error = null): void
    {
        $pedido = property_exists($notificacion, 'pedido') && is_object($notificacion->pedido) && isset($notificacion->pedido->id)
            ? (int) $notificacion->pedido->id
            : null;

        CorreoEnvio::query()->create([
            'destinatario' => $correo,
            'user_id' => $notifiable instanceof User ? $notifiable->id : null,
            'tipo' => class_basename($notificacion),
            'pedido_id' => $pedido,
            'estado' => $estado,
            'tipo_error' => $error === null ? null : class_basename($error),
            'error' => $error === null ? null : mb_substr($error->getMessage(), 0, 1000),
        ]);
    }

    private function correo(object $notifiable, Notification $notificacion): ?string
    {
        if (! method_exists($notifiable, 'routeNotificationFor')) {
            return null;
        }

        $ruta = $notifiable->routeNotificationFor('mail', $notificacion);

        if (is_array($ruta)) {
            $ruta = array_key_first($ruta) ?? null;
        }

        return is_string($ruta) && $ruta !== '' ? $ruta : null;
    }
}
