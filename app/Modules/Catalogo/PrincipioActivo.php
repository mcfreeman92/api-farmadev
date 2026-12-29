<?php

namespace App\Modules\Catalogo;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Catálogo de principios activos (antes eran 6 columnas de texto en el producto).
 *
 * @property int $id
 * @property string $nombre
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('principios_activos')]
#[Fillable(['nombre'])]
class PrincipioActivo extends Model
{
    /**
     * @return BelongsToMany<Producto, $this>
     */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'principio_activo_producto')->withPivot('orden');
    }
}
