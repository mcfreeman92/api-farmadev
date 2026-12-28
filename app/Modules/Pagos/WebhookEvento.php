<?php

namespace App\Modules\Pagos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Aviso recibido de una pasarela. El par pasarela + evento es único, así
 * que un aviso repetido no se procesa dos veces.
 *
 * @property int $id
 * @property Pasarela $pasarela
 * @property string $evento_id
 * @property string|null $tipo
 * @property array<string, mixed>|null $carga
 * @property Carbon|null $procesado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('webhook_eventos')]
#[Fillable(['pasarela', 'evento_id', 'tipo', 'carga', 'procesado_en'])]
class WebhookEvento extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pasarela' => Pasarela::class,
            'carga' => 'array',
            'procesado_en' => 'datetime',
        ];
    }
}
