<?php

namespace App\Modules\Contenido;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Banner programado de la pantalla de entrada, con versión de escritorio y móvil.
 *
 * @property int $id
 * @property string $nombre_interno
 * @property string|null $titulo
 * @property string|null $descripcion
 * @property string|null $etiqueta
 * @property string $imagen_escritorio
 * @property string|null $imagen_movil
 * @property string|null $boton_texto
 * @property string|null $boton_enlace
 * @property string $posicion_texto
 * @property string $opacidad
 * @property int $prioridad
 * @property int $orden
 * @property bool $predeterminado
 * @property bool $activo
 * @property Carbon|null $inicia_en
 * @property Carbon|null $termina_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('banners_login')]
#[Fillable(['nombre_interno', 'titulo', 'descripcion', 'etiqueta', 'imagen_escritorio', 'imagen_movil', 'boton_texto', 'boton_enlace', 'posicion_texto', 'opacidad', 'prioridad', 'orden', 'predeterminado', 'activo', 'inicia_en', 'termina_en'])]
class BannerLogin extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opacidad' => 'decimal:2',
            'prioridad' => 'integer',
            'orden' => 'integer',
            'predeterminado' => 'boolean',
            'activo' => 'boolean',
            'inicia_en' => 'datetime',
            'termina_en' => 'datetime',
        ];
    }
}
