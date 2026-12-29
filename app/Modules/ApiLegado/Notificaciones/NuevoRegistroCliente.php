<?php

namespace App\Modules\ApiLegado\Notificaciones;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso a quien aprueba clientes en la sucursal de un registro nuevo (regla 12).
 */
final class NuevoRegistroCliente extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly User $cliente) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Nuevo registro de cliente pendiente de aprobación')
            ->line($this->mensaje())
            ->line('Entra al panel para revisarlo y aprobarlo.')
            ->action('Abrir el panel', url('/'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => 'Nuevo registro de cliente',
            'mensaje' => $this->mensaje(),
            'cliente_id' => $this->cliente->id,
        ];
    }

    private function mensaje(): string
    {
        $farmacia = $this->cliente->cliente->nombre_farmacia ?? '';

        return trim("Nuevo registro de cliente pendiente de aprobación: {$this->cliente->name} ({$this->cliente->email}) {$farmacia}");
    }
}
