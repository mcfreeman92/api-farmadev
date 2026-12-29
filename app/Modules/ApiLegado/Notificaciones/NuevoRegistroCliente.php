<?php

namespace App\Modules\ApiLegado\Notificaciones;

use App\Models\User;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Aviso a quien aprueba clientes en la sucursal de un registro nuevo (regla 12).
 */
final class NuevoRegistroCliente extends NotificacionConCorreo
{
    public function __construct(public readonly User $cliente)
    {
        parent::__construct();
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
