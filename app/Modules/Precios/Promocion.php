<?php

namespace App\Modules\Precios;

use App\Modules\Catalogo\Producto;
use App\Modules\Sucursales\Sucursal;
use Database\Factories\PromocionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Promoción de un producto, en una sucursal o en todas (sucursal nula).
 * El cálculo vive en el motor de precios (fase 4); aquí solo los datos.
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property TipoPromocion $tipo
 * @property int $producto_id
 * @property int|null $sucursal_id
 * @property string $descuento
 * @property int $cantidad_minima
 * @property int|null $piezas_lleva
 * @property int|null $piezas_paga
 * @property int $jerarquia
 * @property Carbon $inicia_el
 * @property Carbon $termina_el
 * @property string $origen
 * @property string|null $codigo_externo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('promociones')]
#[Fillable([
    'nombre', 'descripcion', 'tipo', 'producto_id', 'sucursal_id', 'descuento', 'cantidad_minima',
    'piezas_lleva', 'piezas_paga', 'jerarquia', 'inicia_el', 'termina_el', 'origen', 'codigo_externo',
])]
#[UseFactory(PromocionFactory::class)]
class Promocion extends Model
{
    /** @use HasFactory<PromocionFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoPromocion::class,
            'descuento' => 'decimal:2',
            'cantidad_minima' => 'integer',
            'piezas_lleva' => 'integer',
            'piezas_paga' => 'integer',
            'jerarquia' => 'integer',
            'inicia_el' => 'date',
            'termina_el' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * Vigentes en una fecha (hora de la instalación, regla 5) para una sucursal.
     *
     * @param  Builder<Promocion>  $query
     */
    public function scopeVigentes(Builder $query, int $sucursalId, ?Carbon $fecha = null): void
    {
        self::limitarAVigentes($query, $sucursalId, $fecha);
    }

    /**
     * Lo mismo que el scope, para usarlo sobre una relación (carga ansiosa).
     *
     * @param  Builder<Promocion>|HasMany<Promocion, Producto>  $query
     */
    public static function limitarAVigentes(Builder|HasMany $query, int $sucursalId, ?Carbon $fecha = null): void
    {
        $dia = ($fecha ?? now())->toDateString();

        $query->where('inicia_el', '<=', $dia)
            ->where('termina_el', '>=', $dia)
            ->where(fn (Builder $q) => $q->where('sucursal_id', $sucursalId)->orWhereNull('sucursal_id'));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('precios')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
