<?php

namespace App\Modules\Inventario;

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cambio de existencia de un producto en una sucursal: entrada, salida,
 * ajuste del panel o sincronización con SAP.
 *
 * @property int $id
 * @property int $producto_id
 * @property int $sucursal_id
 * @property TipoMovimiento $tipo
 * @property int $cantidad
 * @property int $existencia_anterior
 * @property int $existencia_nueva
 * @property string|null $motivo
 * @property int|null $user_id
 * @property Carbon|null $created_at
 */
#[Table('inventario_movimientos')]
#[Fillable(['producto_id', 'sucursal_id', 'tipo', 'cantidad', 'existencia_anterior', 'existencia_nueva', 'motivo', 'user_id'])]
class Movimiento extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tipo' => TipoMovimiento::class];
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
