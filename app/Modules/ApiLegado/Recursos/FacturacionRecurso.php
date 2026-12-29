<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Clientes\DatosFacturacion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Datos fiscales como BillingAddresRes. El campo "rcf" (sic) se conserva
 * porque así lo leen los fronts.
 *
 * @mixin DatosFacturacion
 */
class FacturacionRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DatosFacturacion $datos */
        $datos = $this->resource;

        return [
            'id' => $datos->id,
            'user_id' => $datos->user_id,
            'predeterminada' => $datos->predeterminada ? 1 : null,
            ...self::campos($datos->copia()),
            'created_at' => $datos->created_at,
            'updated_at' => $datos->updated_at,
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function campos(array $datos): array
    {
        return [
            'rcf' => $datos['rfc'] ?? null,
            'razon_social' => $datos['razon_social'] ?? null,
            'regimen_fiscal' => $datos['regimen_fiscal'] ?? null,
            'calle' => $datos['calle'] ?? null,
            'num_ext' => $datos['numero_exterior'] ?? null,
            'num_int' => $datos['numero_interior'] ?? null,
            'colonia' => $datos['colonia'] ?? null,
            'postal' => $datos['codigo_postal'] ?? null,
            'ciudad' => $datos['ciudad'] ?? null,
            'estado' => $datos['estado'] ?? null,
            'cfdi' => $datos['uso_cfdi'] ?? null,
        ];
    }

    /**
     * Nombres de antes => columnas nuevas.
     */
    public const ENTRADA = [
        'rcf' => 'rfc',
        'rfc' => 'rfc',
        'razon_social' => 'razon_social',
        'regimen_fiscal' => 'regimen_fiscal',
        'calle' => 'calle',
        'num_ext' => 'numero_exterior',
        'num_int' => 'numero_interior',
        'colonia' => 'colonia',
        'postal' => 'codigo_postal',
        'ciudad' => 'ciudad',
        'estado' => 'estado',
        'cfdi' => 'uso_cfdi',
    ];
}
