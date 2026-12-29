<?php

namespace App\Modules\Contenido;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Barra de promoción superior con cuenta regresiva opcional.
 *
 * @property int $id
 * @property string $texto
 * @property string|null $imagen
 * @property string|null $enlace
 * @property Carbon|null $cuenta_hasta
 * @property bool $activa
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('barras_promocion')]
#[Fillable(['texto', 'imagen', 'enlace', 'cuenta_hasta', 'activa'])]
class BarraPromocion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cuenta_hasta' => 'datetime',
            'activa' => 'boolean',
        ];
    }
}
