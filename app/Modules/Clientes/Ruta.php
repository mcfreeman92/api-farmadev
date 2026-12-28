<?php

namespace App\Modules\Clientes;

use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Ruta de reparto.
 *
 * @property int $id
 * @property int|null $sucursal_id
 * @property string $nombre
 * @property string|null $descripcion
 * @property bool $activa
 * @property int|null $lista_precio_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('rutas')]
#[Fillable(['sucursal_id', 'nombre', 'descripcion', 'activa', 'lista_precio_id'])]
class Ruta extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * @return HasMany<Cliente, $this>
     */
    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    /**
     * @return HasMany<RutaHorario, $this>
     */
    public function horarios(): HasMany
    {
        return $this->hasMany(RutaHorario::class)->orderBy('dia');
    }
}
