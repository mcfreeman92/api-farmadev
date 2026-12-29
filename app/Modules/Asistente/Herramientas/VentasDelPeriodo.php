<?php

namespace App\Modules\Asistente\Herramientas;

use App\Models\User;
use App\Modules\Reportes\Tablero\Metricas;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Panel: ventas, pedidos, ticket, ganancia, productos y sucursales de un
 * periodo, con los permisos y sucursales de quien pregunta. Solo lee.
 */
final class VentasDelPeriodo implements Tool
{
    public function __construct(private readonly User $usuario, private readonly ?int $sucursal, private readonly Metricas $metricas) {}

    public function description(): string
    {
        return 'Ventas de un periodo (fechas AAAA-MM-DD, máximo un año): total vendido, pedidos, ticket promedio, clientes, ganancia estimada si el usuario puede verla, ventas por día y por sucursal, productos más vendidos y comparación contra el periodo anterior.';
    }

    public function handle(Request $request): string
    {
        if (! $this->usuario->can('pedidos.ver')) {
            return 'Este usuario no tiene permiso para ver ventas.';
        }

        $zona = (string) config('app.timezone');
        $desde = Carbon::createFromFormat('Y-m-d', (string) ($request['desde'] ?? ''), $zona) ?: null;
        $hasta = Carbon::createFromFormat('Y-m-d', (string) ($request['hasta'] ?? ''), $zona) ?: null;

        if ($desde === null || $hasta === null || $hasta->lessThan($desde)) {
            return 'Fechas no válidas. Usa AAAA-MM-DD y que "hasta" no sea antes de "desde".';
        }

        $desde = $desde->max($hasta->copy()->subDays(365));
        $datos = $this->metricas->calcular($this->usuario, $this->sucursal, $desde, $hasta, $this->usuario->esAdministrador() || $this->usuario->can('reportes.ver'));

        return (string) json_encode($datos, JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'desde' => $schema->string()->description('Fecha inicial AAAA-MM-DD')->required(),
            'hasta' => $schema->string()->description('Fecha final AAAA-MM-DD')->required(),
        ];
    }
}
