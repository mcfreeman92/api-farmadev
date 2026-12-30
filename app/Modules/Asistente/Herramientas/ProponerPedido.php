<?php

namespace App\Modules\Asistente\Herramientas;

use App\Models\User;
use App\Modules\Carrito\Disponibilidad;
use App\Modules\Catalogo\Producto;
use App\Modules\Precios\MotorPrecios;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Tienda: arma una propuesta de pedido. No toca el carrito ni crea el
 * pedido: el cliente la revisa y la confirma en la tienda.
 */
final class ProponerPedido implements Tool
{
    /** @var list<array{producto_id: int, nombre: string, cantidad: int, total: string}> */
    public array $renglones = [];

    public function __construct(
        private readonly User $cliente,
        private readonly Disponibilidad $disponibilidad,
        private readonly MotorPrecios $motor,
    ) {}

    public function description(): string
    {
        return 'Arma la propuesta de pedido con los productos y cantidades que el cliente pidió (usa ids de BuscarEnCatalogo). Ajusta cantidades a lo que se puede comprar y regresa totales. La propuesta reemplaza a la anterior; el cliente la confirma en la tienda.';
    }

    public function handle(Request $request): string
    {
        $pedidos = array_slice(is_array($request['renglones'] ?? null) ? $request['renglones'] : [], 0, 50);
        $this->renglones = [];
        $avisos = [];

        foreach ($pedidos as $renglon) {
            $producto = Producto::query()->activos()->with(['promociones' => fn ($p) => Promocion::limitarAVigentes($p, (int) $this->cliente->sucursal_id)])->find((int) ($renglon['producto_id'] ?? 0));
            $precio = $producto ? Precio::query()->where('producto_id', $producto->id)->where('sucursal_id', $this->cliente->sucursal_id)->first() : null;

            if (! $producto || ! $precio || $precio->precio === null) {
                $avisos[] = 'El producto '.(int) ($renglon['producto_id'] ?? 0).' no se vende en tu sucursal.';

                continue;
            }

            $cantidad = min(max(1, (int) ($renglon['cantidad'] ?? 1)), $this->disponibilidad->maximo($this->cliente, $producto, false));

            if ($cantidad <= 0) {
                $avisos[] = $producto->nombre.' no se puede agregar: no hay existencia o ya llegaste al límite permitido.';

                continue;
            }

            if ($cantidad < (int) ($renglon['cantidad'] ?? 1)) {
                $avisos[] = $producto->nombre.': solo se pueden '.$cantidad.' piezas.';
            }

            $this->renglones[] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'cantidad' => $cantidad,
                'total' => number_format($this->motor->cotizar($producto, $precio, $cantidad, $producto->promociones)->total, 2, '.', ''),
            ];
        }

        return (string) json_encode([
            'renglones' => $this->renglones,
            'total' => number_format(array_sum(array_map(fn (array $r) => (float) $r['total'], $this->renglones)), 2, '.', ''),
            'avisos' => $avisos,
        ], JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'renglones' => $schema->array()->items($schema->object([
                'producto_id' => $schema->integer()->required(),
                'cantidad' => $schema->integer()->required(),
            ]))->required(),
        ];
    }
}
