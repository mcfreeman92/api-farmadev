<?php

namespace App\Modules\Precios;

use App\Modules\Catalogo\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $lista_precio_id
 * @property int $producto_id
 * @property string $precio
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lista_precio_productos')]
#[Fillable(['lista_precio_id', 'producto_id', 'precio'])]
class ListaPrecioProducto extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['precio' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
