<?php

namespace App\Modules\Contenido;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Correo de marketing.
 *
 * @property int $id
 * @property string $asunto
 * @property string $cuerpo
 * @property string|null $imagen
 * @property string|null $enlace
 * @property Carbon|null $enviada_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('campanas_correo')]
#[Fillable(['asunto', 'cuerpo', 'imagen', 'enlace', 'enviada_en'])]
class CampanaCorreo extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enviada_en' => 'datetime',
        ];
    }
}
