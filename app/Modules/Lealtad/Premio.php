<?php

namespace App\Modules\Lealtad;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Premio que se canjea con puntos.
 *
 * @property int $id
 * @property int $bolsa_id
 * @property string $nombre
 * @property string|null $categoria
 * @property string|null $descripcion
 * @property string|null $imagen
 * @property int $puntos
 * @property string|null $sku
 * @property int|null $limite_por_cliente
 * @property string $costo_unitario
 * @property Carbon|null $vigente_hasta
 * @property string|null $entrega
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_premios')]
#[Fillable(['bolsa_id', 'nombre', 'categoria', 'descripcion', 'imagen', 'puntos', 'sku', 'limite_por_cliente', 'costo_unitario', 'vigente_hasta', 'entrega', 'activo'])]
class Premio extends Model
{
    public const CATEGORIAS = ['Descuento', 'Equipo médico', 'Promocional'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'puntos' => 'integer',
            'limite_por_cliente' => 'integer',
            'costo_unitario' => 'decimal:2',
            'vigente_hasta' => 'date',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Bolsa, $this>
     */
    public function bolsa(): BelongsTo
    {
        return $this->belongsTo(Bolsa::class);
    }

    /**
     * @return HasMany<PremioExistencia, $this>
     */
    public function existencias(): HasMany
    {
        return $this->hasMany(PremioExistencia::class, 'premio_id');
    }
}
