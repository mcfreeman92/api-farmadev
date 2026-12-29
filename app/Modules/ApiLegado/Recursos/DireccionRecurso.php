<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Clientes\DireccionEnvio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dirección de envío como ShippingAddresRes.
 *
 * @mixin DireccionEnvio
 */
class DireccionRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DireccionEnvio $direccion */
        $direccion = $this->resource;

        return [
            'id' => $direccion->id,
            'user_id' => $direccion->user_id,
            ...self::campos($direccion->copia()),
            'predeterminada' => $direccion->predeterminada ? 1 : null,
            'created_at' => $direccion->created_at,
            'updated_at' => $direccion->updated_at,
            'name' => $direccion->user?->sucursal->nombre ?? 'Sin sucursal',
        ];
    }

    /**
     * Pasa una dirección (o su copia guardada en el pedido) a los nombres de antes.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function campos(array $datos): array
    {
        return [
            'nombre' => $datos['nombre'] ?? null,
            'calle' => $datos['calle'] ?? null,
            'num_ext' => $datos['numero_exterior'] ?? null,
            'num_int' => $datos['numero_interior'] ?? null,
            'colonia' => $datos['colonia'] ?? null,
            'postal' => $datos['codigo_postal'] ?? null,
            'ciudad' => $datos['ciudad'] ?? null,
            'estado' => $datos['estado'] ?? null,
            'anotaciones' => $datos['referencias'] ?? null,
        ];
    }

    /**
     * Nombres de antes => columnas nuevas, para guardar lo que manda el front.
     */
    public const ENTRADA = [
        'nombre' => 'nombre',
        'calle' => 'calle',
        'num_ext' => 'numero_exterior',
        'num_int' => 'numero_interior',
        'colonia' => 'colonia',
        'postal' => 'codigo_postal',
        'ciudad' => 'ciudad',
        'estado' => 'estado',
        'anotaciones' => 'referencias',
    ];
}
