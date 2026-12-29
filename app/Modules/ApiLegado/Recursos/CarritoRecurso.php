<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\ApiLegado\PreciosLegado;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Catalogo\Producto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Renglón del carrito como CartUserRes. "all_sale" es el importe con IVA que
 * da el motor de precios; si el producto no tiene precio en la sucursal del
 * cliente sale en 0 y con "sin_precio" en true (regla 8).
 *
 * @mixin CarritoItem
 */
class CarritoRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CarritoItem $item */
        $item = $this->resource;
        $producto = $item->producto;
        $objeto = null;

        if ($producto instanceof Producto) {
            $cotizacion = app(PreciosLegado::class)->cotizar($producto, $item->cantidad);
            $objeto = ProductoRecurso::make($producto)->resolve($request);
            $objeto['all_sale'] = $cotizacion->total ?? 0;
            $objeto['sin_precio'] = $cotizacion === null;
        }

        return [
            'id' => $item->id,
            'product_id' => $item->producto_id,
            'user_id' => $item->user_id,
            'cant' => $item->cantidad,
            'product_obj' => $objeto,
        ];
    }
}
