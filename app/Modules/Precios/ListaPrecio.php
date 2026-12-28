<?php

namespace App\Modules\Precios;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Lista de precios especial. Se asigna a un cliente, a una ruta o a una
 * sucursal; gana la del cliente, luego la de su ruta y luego la de su
 * sucursal. Un producto que no está en la lista usa el precio normal.
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property bool $activa
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('listas_precios')]
#[Fillable(['nombre', 'descripcion', 'activa'])]
class ListaPrecio extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    /**
     * @return HasMany<ListaPrecioProducto, $this>
     */
    public function productos(): HasMany
    {
        return $this->hasMany(ListaPrecioProducto::class);
    }
}
