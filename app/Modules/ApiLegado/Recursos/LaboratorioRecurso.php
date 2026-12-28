<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Catalogo\Laboratorio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Laboratorio
 */
class LaboratorioRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Laboratorio $laboratorio */
        $laboratorio = $this->resource;

        return [
            'id' => $laboratorio->id,
            'name' => $laboratorio->nombre,
            'products_count' => $this->whenCounted('productos'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function basico(Laboratorio $laboratorio): array
    {
        return [
            'id' => $laboratorio->id,
            'name' => $laboratorio->nombre,
            'created_at' => $laboratorio->created_at,
            'updated_at' => $laboratorio->updated_at,
            'deleted_at' => $laboratorio->deleted_at,
        ];
    }
}
