<?php

namespace App\Modules\Precios;

use App\Modules\Catalogo\Producto;
use App\Modules\Sucursales\Sucursal;
use Database\Factories\PrecioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Precio y existencia de un producto en una sucursal. Un precio nulo
 * significa que el producto no se vende ahí (regla 8).
 *
 * @property int $id
 * @property int $producto_id
 * @property int $sucursal_id
 * @property string|null $precio
 * @property int $existencia
 * @property int $existencia_minima
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('producto_sucursal')]
#[Fillable(['producto_id', 'sucursal_id', 'precio', 'existencia', 'existencia_minima'])]
#[UseFactory(PrecioFactory::class)]
class Precio extends Model
{
    /** @use HasFactory<PrecioFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'existencia' => 'integer',
        ];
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
}
