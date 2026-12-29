<?php

namespace App\Modules\Catalogo;

use App\Modules\Pedidos\PedidoLinea;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sucursales\Sucursal;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $sku
 * @property string|null $codigo_barras
 * @property string|null $codigo_sap
 * @property string $slug
 * @property string $nombre
 * @property string|null $descripcion_corta
 * @property string|null $descripcion
 * @property string|null $imagen
 * @property int|null $laboratorio_id
 * @property string|null $departamento
 * @property string|null $presentacion
 * @property int|null $piezas_por_caja
 * @property string $iva_tasa
 * @property string|null $costo
 * @property int $venta_maxima_diaria
 * @property bool $temporada
 * @property bool $remate
 * @property Carbon|null $caducidad
 * @property bool $activo
 * @property Carbon|null $sap_actualizado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Laboratorio|null $laboratorio
 * @property-read Precio|null $precioEnSucursal
 */
#[Table('productos')]
#[Fillable([
    'sku', 'codigo_barras', 'codigo_sap', 'slug', 'nombre', 'descripcion_corta', 'descripcion',
    'imagen', 'laboratorio_id', 'departamento', 'presentacion', 'piezas_por_caja', 'iva_tasa',
    'costo', 'venta_maxima_diaria', 'temporada', 'remate', 'caducidad', 'activo', 'sap_actualizado_en',
])]
#[Hidden(['costo'])]
#[UseFactory(ProductoFactory::class)]
class Producto extends Model
{
    /** @use HasFactory<ProductoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'iva_tasa' => 'decimal:2',
            'costo' => 'decimal:2',
            'venta_maxima_diaria' => 'integer',
            'piezas_por_caja' => 'integer',
            'temporada' => 'boolean',
            'remate' => 'boolean',
            'activo' => 'boolean',
            'caducidad' => 'date',
            'sap_actualizado_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Laboratorio, $this>
     */
    public function laboratorio(): BelongsTo
    {
        return $this->belongsTo(Laboratorio::class);
    }

    /**
     * @return BelongsToMany<Categoria, $this>
     */
    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(Categoria::class, 'categoria_producto');
    }

    /**
     * @return BelongsToMany<PrincipioActivo, $this>
     */
    public function principiosActivos(): BelongsToMany
    {
        return $this->belongsToMany(PrincipioActivo::class, 'principio_activo_producto')
            ->withPivot('orden')
            ->orderByPivot('orden');
    }

    /**
     * @return HasMany<ProductoImagen, $this>
     */
    public function imagenes(): HasMany
    {
        return $this->hasMany(ProductoImagen::class)->orderBy('orden');
    }

    /**
     * @return BelongsToMany<Producto, $this>
     */
    public function relacionados(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'producto_relacionado', 'producto_id', 'relacionado_id');
    }

    /**
     * Precio y existencia en todas las sucursales.
     *
     * @return HasMany<Precio, $this>
     */
    public function precios(): HasMany
    {
        return $this->hasMany(Precio::class);
    }

    /**
     * Precio en una sucursal. Se usa con conSucursal() para traerlo en la
     * misma consulta que el listado.
     *
     * @return HasOne<Precio, $this>
     */
    public function precioEnSucursal(): HasOne
    {
        return $this->hasOne(Precio::class);
    }

    /**
     * @return HasMany<Promocion, $this>
     */
    public function promociones(): HasMany
    {
        return $this->hasMany(Promocion::class);
    }

    /**
     * @return HasMany<PedidoLinea, $this>
     */
    public function lineasDePedido(): HasMany
    {
        return $this->hasMany(PedidoLinea::class);
    }

    /**
     * Carga el precio de una sucursal sin consultar producto por producto.
     *
     * @param  Builder<Producto>  $query
     */
    public function scopeConSucursal(Builder $query, Sucursal|int $sucursal): void
    {
        $id = $sucursal instanceof Sucursal ? $sucursal->id : $sucursal;

        $query->with(['precioEnSucursal' => fn (HasOne $relacion) => $relacion->where('sucursal_id', $id)]);
    }

    /**
     * @param  Builder<Producto>  $query
     */
    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('catalogo')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
