<?php

namespace App\Modules\Lealtad;

use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Existencia de un premio en una sucursal.
 *
 * @property int $id
 * @property int $premio_id
 * @property int $sucursal_id
 * @property int $existencia
 * @property int $apartados
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_premio_existencias')]
#[Fillable(['premio_id', 'sucursal_id', 'existencia', 'apartados'])]
class PremioExistencia extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'existencia' => 'integer',
            'apartados' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Premio, $this>
     */
    public function premio(): BelongsTo
    {
        return $this->belongsTo(Premio::class);
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }
}
