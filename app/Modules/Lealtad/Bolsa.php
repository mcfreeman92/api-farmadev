<?php

namespace App\Modules\Lealtad;

use App\Modules\Catalogo\Laboratorio;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Bolsa de puntos: general o de un laboratorio.
 *
 * @property int $id
 * @property TipoBolsa $tipo
 * @property int|null $laboratorio_id
 * @property string $nombre
 * @property string|null $descripcion
 * @property string|null $condiciones
 * @property string|null $logo
 * @property bool $activa
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_bolsas')]
#[Fillable(['tipo', 'laboratorio_id', 'nombre', 'descripcion', 'condiciones', 'logo', 'activa'])]
class Bolsa extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoBolsa::class,
            'activa' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Laboratorio, $this>
     */
    public function laboratorio(): BelongsTo
    {
        return $this->belongsTo(Laboratorio::class);
    }

    /**
     * @return HasMany<Campana, $this>
     */
    public function campanas(): HasMany
    {
        return $this->hasMany(Campana::class, 'bolsa_id');
    }

    /**
     * @return HasMany<Regla, $this>
     */
    public function reglas(): HasMany
    {
        return $this->hasMany(Regla::class, 'bolsa_id');
    }

    /**
     * @return HasMany<Premio, $this>
     */
    public function premios(): HasMany
    {
        return $this->hasMany(Premio::class, 'bolsa_id');
    }
}
