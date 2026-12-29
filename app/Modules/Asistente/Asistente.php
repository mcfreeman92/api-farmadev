<?php

namespace App\Modules\Asistente;

use Illuminate\Contracts\Config\Repository as Config;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Throwable;

/**
 * Corre un agente con el proveedor y la llave que el administrador cargó.
 * La llave se pone en config() solo para esta petición.
 */
final class Asistente
{
    public const MAX_HISTORIAL = 20;

    public function __construct(private readonly Config $config) {}

    public function disponible(string $donde): bool
    {
        $configuracion = Configuracion::actual();

        return $configuracion->lista() && ($donde === 'panel' ? $configuracion->en_panel : $configuracion->en_tienda);
    }

    /**
     * @param  list<array{rol: string, texto: string}>  $historial
     */
    public function preguntar(Agent&ConHistorial $agente, string $mensaje, array $historial = []): string
    {
        $configuracion = Configuracion::actual();

        if (! $configuracion->lista()) {
            throw new ErrorDelAsistente('El asistente no está configurado.');
        }

        $proveedor = (string) $configuracion->proveedor;
        $this->config->set("ai.providers.{$proveedor}.key", $configuracion->api_key);
        $agente->conHistorial($this->mensajes($historial));

        try {
            return trim($agente->prompt($mensaje, provider: $proveedor, model: $configuracion->modelo ?: null, timeout: 60)->text);
        } catch (Throwable $error) {
            report($error);

            throw new ErrorDelAsistente('El asistente no pudo responder. Revisa el proveedor y la llave en Configuraciones, o intenta más tarde.');
        }
    }

    /**
     * @param  list<array{rol: string, texto: string}>  $historial
     * @return list<Message>
     */
    private function mensajes(array $historial): array
    {
        return array_map(
            fn (array $m) => $m['rol'] === 'asistente' ? new AssistantMessage($m['texto']) : new UserMessage($m['texto']),
            array_slice($historial, -self::MAX_HISTORIAL),
        );
    }
}
