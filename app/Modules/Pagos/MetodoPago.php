<?php

namespace App\Modules\Pagos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Métodos de pago que el ecommerce muestra (logos e información).
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $imagen
 * @property int $orden
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('metodos_pago')]
#[Fillable(['nombre', 'imagen', 'orden', 'activo'])]
class MetodoPago extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activo' => 'boolean', 'orden' => 'integer'];
    }
}
