<?php

namespace App\Modules\Carrito;

use App\Models\User;
use App\Modules\Catalogo\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una línea del carrito guardado del cliente. No se vacía sola (regla 7).
 *
 * @property int $id
 * @property int $user_id
 * @property int $producto_id
 * @property int $cantidad
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('carrito_items')]
#[Fillable(['user_id', 'producto_id', 'cantidad'])]
class CarritoItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['cantidad' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
