<?php

namespace App\Modules\Asistente;

use App\Modules\Asistente\Herramientas\BuscarEnCatalogo;
use App\Modules\Asistente\Herramientas\ProponerPedido;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

/**
 * Asistente de la tienda: busca productos y arma pedidos que el cliente
 * confirma. No crea pedidos ni cobra.
 */
#[MaxSteps(8)]
final class AgenteTienda implements Agent, ConHistorial, Conversational, HasTools
{
    use Promptable;

    /** @var list<Message> */
    private array $mensajes = [];

    public function __construct(
        private readonly BuscarEnCatalogo $buscar,
        public readonly ProponerPedido $proponer,
        private readonly string $tienda,
        private readonly ?string $extra = null,
    ) {}

    public function instructions(): string
    {
        return implode("\n", array_filter([
            'Eres el asistente de compras de '.$this->tienda.', una tienda en línea de productos farmacéuticos para negocios. Responde en español, breve y amable.',
            'Usa BuscarEnCatalogo para encontrar productos; nunca inventes productos, precios ni existencias.',
            'Cuando el cliente quiera pedir, usa ProponerPedido con los ids y cantidades, y dile el total. Aclara que la propuesta aparece en pantalla para que la confirme; tú no creas el pedido ni cobras.',
            'No des consejos médicos ni dosis: si te los piden, sugiere consultar a un médico o farmacéutico.',
            'Habla solo de la tienda, sus productos y pedidos.',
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
        return [$this->buscar, $this->proponer];
    }
}
