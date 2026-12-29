<?php

namespace App\Modules\Clientes;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Meta de venta de un vendedor en un mes (periodo AAAA-MM).
 *
 * @property int $id
 * @property int $user_id
 * @property string $periodo
 * @property string $monto
 */
#[Table('vendedor_metas')]
#[Fillable(['user_id', 'periodo', 'monto'])]
class VendedorMeta extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['monto' => 'decimal:2'];
    }
}
