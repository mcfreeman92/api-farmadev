<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Sucursales\Sucursal;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Sucursal
 */
class SucursalRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Sucursal $sucursal */
        $sucursal = $this->resource;

        return [
            'id' => $sucursal->id,
            'name' => $sucursal->nombre,
            'logo' => Archivos::url($sucursal->logo),
            'description' => $sucursal->descripcion,
            'address' => $sucursal->direccion,
            'phone' => $sucursal->telefono,
            'email' => $sucursal->correo,
            'whatsapp' => $sucursal->whatsapp,
            'status' => $sucursal->activa ? 1 : 0,
            'created_at' => $sucursal->created_at,
            'updated_at' => $sucursal->updated_at,
        ];
    }
}
