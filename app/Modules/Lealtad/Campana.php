<?php

namespace App\Modules\Lealtad;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Campaña de una bolsa con vigencia.
 *
 * @property int $id
 * @property int $bolsa_id
 * @property string $nombre
 * @property Carbon $inicia_el
 * @property Carbon $termina_el
 * @property bool $activa
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_campanas')]
#[Fillable(['bolsa_id', 'nombre', 'inicia_el', 'termina_el', 'activa'])]
class Campana extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inicia_el' => 'date',
            'termina_el' => 'date',
            'activa' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Bolsa, $this>
     */
    public function bolsa(): BelongsTo
    {
        return $this->belongsTo(Bolsa::class);
    }
}
