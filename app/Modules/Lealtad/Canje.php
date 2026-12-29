<?php

namespace App\Modules\Lealtad;

use App\Models\User;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Canje de un premio, con su flujo de estados.
 *
 * @property int $id
 * @property string $folio
 * @property int $user_id
 * @property int|null $sucursal_id
 * @property int $bolsa_id
 * @property int $premio_id
 * @property int $puntos
 * @property EstadoCanje $estado
 * @property string|null $notas
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_canjes')]
#[Fillable(['folio', 'user_id', 'sucursal_id', 'bolsa_id', 'premio_id', 'puntos', 'estado', 'notas'])]
class Canje extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => 'solicitado',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'puntos' => 'integer',
            'estado' => EstadoCanje::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * @return BelongsTo<Bolsa, $this>
     */
    public function bolsa(): BelongsTo
    {
        return $this->belongsTo(Bolsa::class);
    }

    /**
     * @return BelongsTo<Premio, $this>
     */
    public function premio(): BelongsTo
    {
        return $this->belongsTo(Premio::class);
    }

    /**
     * @return HasMany<CanjeHistorial, $this>
     */
    public function historial(): HasMany
    {
        return $this->hasMany(CanjeHistorial::class, 'canje_id');
    }
}
