<?php

namespace App\Modules\Asistente;

use App\Modules\Asistente\Herramientas\ConsultarProductos;
use App\Modules\Asistente\Herramientas\VentasDelPeriodo;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

/**
 * Asistente del panel: contesta preguntas de ventas, ganancias y productos
 * con consultas de solo lectura y los permisos de quien pregunta.
 */
#[MaxSteps(8)]
final class AgentePanel implements Agent, ConHistorial, Conversational, HasTools
{
    use Promptable;

    /** @var list<Message> */
    private array $mensajes = [];

    public function __construct(
        private readonly VentasDelPeriodo $ventas,
        private readonly ConsultarProductos $productos,
        private readonly string $hoy,
        private readonly ?string $extra = null,
    ) {}

    public function instructions(): string
    {
        return implode("\n", array_filter([
            'Eres el asistente del panel de administración de una distribuidora farmacéutica. Responde en español, con cifras claras en pesos mexicanos.',
            'Hoy es '.$this->hoy.'. Usa VentasDelPeriodo para ventas, pedidos, ticket, ganancia y productos más vendidos, y ConsultarProductos para precios y existencias.',
            'Contesta solo con lo que regresan las herramientas; si un dato no está (por ejemplo la ganancia sin costo cargado o sin permiso), dilo. Nunca inventes cifras.',
            'Solo puedes consultar; no cambias nada en el sistema.',
            $this->extra,
        ]));
    }

    public function conHistorial(array $mensajes): void
    {
        $this->mensajes = $mensajes;
    }

    public function messages(): iterable
    {
        return $this->mensajes;
    }

    public function tools(): iterable
    {
        return [$this->ventas, $this->productos];
    }
}
