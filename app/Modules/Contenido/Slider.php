<?php

namespace App\Modules\Contenido;

use App\Modules\Catalogo\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Banner del carrusel del ecommerce, con productos opcionales.
 *
 * @property int $id
 * @property string|null $titulo
 * @property string $imagen
 * @property string|null $enlace
 * @property string|null $tipo
 * @property Dispositivo $dispositivo
 * @property int $orden
 * @property bool $activo
 * @property Carbon|null $inicia_en
 * @property Carbon|null $termina_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('sliders')]
#[Fillable(['titulo', 'imagen', 'enlace', 'tipo', 'dispositivo', 'orden', 'activo', 'inicia_en', 'termina_en'])]
class Slider extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'dispositivo' => 'todos',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dispositivo' => Dispositivo::class,
            'orden' => 'integer',
            'activo' => 'boolean',
            'inicia_en' => 'datetime',
            'termina_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Producto, $this>
     */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'producto_slider');
    }
}
