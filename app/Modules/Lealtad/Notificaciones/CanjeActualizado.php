<?php

namespace App\Modules\Lealtad\Notificaciones;

use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\EstadoCanje;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Support\NotificacionConCorreo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Al cliente: su canje cambió de estado. Si lo canceló él mismo no se le
 * manda correo, solo queda el aviso en la campana.
 */
final class CanjeActualizado extends NotificacionConCorreo
{
    /** El estado se guarda aquí porque la cola relee el canje y puede haber cambiado otra vez. */
    public function __construct(
        public readonly Canje $canje,
        public readonly EstadoCanje $estado,
        public readonly ?string $motivo,
        public readonly bool $conCorreo,
    ) {
        parent::__construct();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->conCorreo ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->canje->loadMissing(['premio', 'bolsa', 'user']);
        $folio = $this->canje->folio;
        $premio = $this->canje->premio->nombre;
        $puntos = number_format($this->canje->puntos);

        [$asunto, $lineas] = match ($this->estado) {
            EstadoCanje::Aprobado => ["Tu canje {$folio} fue aprobado", ["Aprobamos tu canje de {$premio}. Estamos por prepararlo y te avisaremos cuando esté listo."]],
            EstadoCanje::EnPreparacion => ["Estamos preparando tu canje {$folio}", [
                "Tu canje de {$premio} ya está en preparación.",
                filled($this->canje->premio->entrega) ? 'Entrega: '.$this->canje->premio->entrega : null,
            ]],
            EstadoCanje::Entregado => ["Tu canje {$folio} fue entregado", [
                "Entregamos tu canje de {$premio}. ¡Que lo disfrutes!",
                "Los {$puntos} puntos utilizados ya quedaron descontados de {$this->canje->bolsa->nombre}.",
            ]],
            EstadoCanje::Cancelado => ["Tu canje {$folio} fue cancelado", ["Tu canje de {$premio} fue cancelado.", $this->motivo(), $this->devolucion()]],
            EstadoCanje::Rechazado => ["No pudimos aprobar tu canje {$folio}", ["No pudimos aprobar tu canje de {$premio}.", $this->motivo(), $this->devolucion()]],
            EstadoCanje::Solicitado => ["Recibimos tu canje {$folio}", ["Recibimos tu canje de {$premio}."]],
        };

        $correo = (new MailMessage)->subject($asunto)->greeting('Hola '.$this->canje->user->name);

        foreach (array_filter($lineas) as $linea) {
            $correo->line($linea);
        }

        return $correo->line('Puedes ver el detalle en Mi Lealtad.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->canje->loadMissing('premio');
        $estado = mb_strtolower($this->estado->nombre());

        return [
            'titulo' => "Canje {$this->canje->folio} {$estado}",
            'mensaje' => "Tu canje de \"{$this->canje->premio->nombre}\" está {$estado}.",
            'canje_id' => $this->canje->id,
        ];
    }

    private function motivo(): ?string
    {
        return filled($this->motivo) ? 'Motivo: '.$this->motivo : null;
    }

    private function devolucion(): string
    {
        $saldo = app(Monedero::class)->disponible($this->canje->user_id, $this->canje->bolsa_id);

        return 'Tus '.number_format($this->canje->puntos)." puntos regresaron a {$this->canje->bolsa->nombre}. Tu saldo disponible ahora es de ".number_format($saldo).' pts.';
    }
}
