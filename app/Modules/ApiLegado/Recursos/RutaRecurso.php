<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Clientes\Ruta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ruta
 */
class RutaRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Ruta $ruta */
        $ruta = $this->resource;

        return [
            'id' => $ruta->id,
            'name' => $ruta->nombre,
            'description' => $ruta->descripcion,
            'created_at' => $ruta->created_at,
            'updated_at' => $ruta->updated_at,
        ];
    }
}
