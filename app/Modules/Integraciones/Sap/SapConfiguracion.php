<?php

namespace App\Modules\Integraciones\Sap;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Una sola fila: la conexión con SAP (cifrada) y las equivalencias.
 *
 * @property int $id
 * @property array<string, string>|null $conexion
 * @property array<string, mixed>|null $mapeo
 * @property int $cada_minutos
 */
#[Table('sap_configuracion')]
#[Fillable(['conexion', 'mapeo', 'cada_minutos'])]
#[Hidden(['conexion'])]
class SapConfiguracion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['conexion' => 'encrypted:array', 'mapeo' => 'array', 'cada_minutos' => 'integer'];
    }
}
