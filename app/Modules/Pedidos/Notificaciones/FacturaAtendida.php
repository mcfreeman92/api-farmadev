<?php

namespace App\Modules\Pedidos\Notificaciones;

use App\Modules\Pedidos\SolicitudFactura;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Al cliente: su factura está lista o no se pudo emitir.
 */
final class FacturaAtendida extends NotificacionConCorreo
{
    public function __construct(public readonly SolicitudFactura $solicitud)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $folio = $this->solicitud->pedido->folio ?? '';
        $correo = (new MailMessage)->subject($this->emitida() ? 'Tu factura del pedido '.$folio.' está lista' : 'Sobre la factura del pedido '.$folio);
        $correo->line($this->mensaje());

        if ($this->solicitud->respuesta) {
            $correo->line($this->solicitud->respuesta);
        }

        return $correo;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => $this->emitida() ? 'Factura lista' : 'Factura no emitida',
            'mensaje' => $this->mensaje(),
            'pedido_id' => $this->solicitud->pedido_id,
        ];
    }

    private function emitida(): bool
    {
        return $this->solicitud->estado === 'emitida';
    }

    private function mensaje(): string
    {
        $folio = $this->solicitud->pedido->folio ?? '';

        return $this->emitida()
            ? 'Ya puedes descargar la factura del pedido '.$folio.' en tu historial de pedidos.'
            : 'No pudimos emitir la factura del pedido '.$folio.'.';
    }
}
