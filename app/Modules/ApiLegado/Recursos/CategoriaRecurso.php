<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Catalogo\Categoria;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Categoria
 */
class CategoriaRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Categoria $categoria */
        $categoria = $this->resource;

        return [
            ...self::basico($categoria),
            'products_count' => $this->whenCounted('productos'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function basico(Categoria $categoria): array
    {
        return [
            'id' => $categoria->id,
            'name' => $categoria->nombre,
            'desc' => $categoria->descripcion,
            'img' => Archivos::url($categoria->imagen),
            'created_at' => $categoria->created_at,
            'updated_at' => $categoria->updated_at,
        ];
    }
}
