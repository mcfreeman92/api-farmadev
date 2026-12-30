<?php

namespace App\Modules\Contenido;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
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
 * @property string $punto_focal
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
#[Fillable(['nombre_interno', 'titulo', 'descripcion', 'etiqueta', 'imagen_escritorio', 'imagen_movil', 'boton_texto', 'boton_enlace', 'posicion_texto', 'punto_focal', 'opacidad', 'prioridad', 'orden', 'predeterminado', 'activo', 'inicia_en', 'termina_en'])]
class BannerLogin extends Model
{
    /** Valores que ya leen los fronts. */
    public const POSICIONES = [
        'bottom-left' => 'Inferior izquierda',
        'center-left' => 'Centro izquierda',
        'top-left' => 'Superior izquierda',
    ];

    /**
     * Mayor prioridad primero; si empatan, el orden en que se acomodaron.
     *
     * @param  Builder<BannerLogin>  $query
     */
    public function scopeEnOrden(Builder $query): void
    {
        $query->orderByDesc('prioridad')->orderBy('orden')->orderBy('id');
    }

    /**
     * Los que puede necesitar un front: el predeterminado, los vigentes y
     * los programados. El front elige cuál mostrar a cada hora.
     *
     * @param  Builder<BannerLogin>  $query
     */
    public function scopePublicables(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('predeterminado', true)
            ->orWhere(fn (Builder $c) => $c
                ->where('activo', true)
                ->where(fn (Builder $f) => $f->whereNull('termina_en')->orWhere('termina_en', '>', now()))));
    }

    /**
     * @return 'predeterminado'|'inactivo'|'programado'|'vencido'|'vigente'
     */
    public function estado(): string
    {
        return match (true) {
            $this->predeterminado => 'predeterminado',
            ! $this->activo => 'inactivo',
            $this->inicia_en !== null && $this->inicia_en->isFuture() => 'programado',
            $this->termina_en !== null && $this->termina_en->isPast() => 'vencido',
            default => 'vigente',
        };
    }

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
