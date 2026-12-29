<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Carrito\Favorito;
use App\Modules\Catalogo\Producto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Favorito
 */
class FavoritoRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Favorito $favorito */
        $favorito = $this->resource;

        return [
            'id' => $favorito->id,
            'product_id' => $favorito->producto_id,
            'user_id' => $favorito->user_id,
            'product_obj' => $favorito->producto instanceof Producto
                ? ProductoRecurso::make($favorito->producto)->resolve($request)
                : null,
        ];
    }
}
