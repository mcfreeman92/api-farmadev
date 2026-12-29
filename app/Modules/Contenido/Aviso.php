<?php

namespace App\Modules\Contenido;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Ventana de anuncio al abrir el ecommerce.
 *
 * @property int $id
 * @property string $imagen
 * @property string|null $enlace
 * @property bool $activo
 * @property Carbon|null $inicia_en
 * @property Carbon|null $termina_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('avisos')]
#[Fillable(['imagen', 'enlace', 'activo', 'inicia_en', 'termina_en'])]
class Aviso extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'inicia_en' => 'datetime',
            'termina_en' => 'datetime',
        ];
    }
}
