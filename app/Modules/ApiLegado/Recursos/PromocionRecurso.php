<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\ApiLegado\PreciosLegado;
use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Promoción como PromosRes, con el producto completo.
 *
 * @mixin Promocion
 */
class PromocionRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Promocion $promocion */
        $promocion = $this->resource;

        return [
            'id' => $promocion->id,
            'product_id' => $promocion->producto_id,
            'name' => $promocion->nombre,
            'description' => $promocion->descripcion,
            'discount' => (float) $promocion->descuento,
            'type' => PreciosLegado::tipo($promocion->tipo),
            'hierarchy' => $promocion->jerarquia,
            'min_quantity' => $promocion->cantidad_minima,
            'total_pieces' => $promocion->piezas_lleva,
            'pieces_to_pay' => $promocion->piezas_paga,
            'start_date' => $promocion->inicia_el->toDateString(),
            'end_date' => $promocion->termina_el->toDateString(),
            'created_at' => $promocion->created_at,
            'updated_at' => $promocion->updated_at,
            'product' => $promocion->producto instanceof Producto
                ? ProductoRecurso::make($promocion->producto)->resolve($request)
                : null,
        ];
    }
}
