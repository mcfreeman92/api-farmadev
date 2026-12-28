<?php

namespace App\Modules\Pedidos;

use App\Models\User;
use App\Modules\Clientes\DatosFacturacion;
use App\Modules\Clientes\DireccionEnvio;
use App\Modules\Pagos\Pago;
use App\Modules\Sucursales\Sucursal;
use Database\Factories\PedidoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $folio
 * @property string $canal
 * @property int $user_id
 * @property int $sucursal_id
 * @property int|null $capturado_por
 * @property int|null $vendedor_id
 * @property string|null $forma_pago
 * @property TipoEntrega $tipo_entrega
 * @property TipoComprobante $tipo_comprobante
 * @property int $estado_pago_id
 * @property int $estado_envio_id
 * @property string $subtotal
 * @property string $descuento
 * @property string $iva
 * @property string $total
 * @property int|null $direccion_envio_id
 * @property int|null $datos_facturacion_id
 * @property array<string, mixed>|null $direccion_envio
 * @property array<string, mixed>|null $datos_facturacion
 * @property string|null $referencia_pago_url
 * @property string|null $notas
 * @property array<string, mixed>|null $datos_legado
 * @property string|null $clave_idempotencia
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('pedidos')]
#[Fillable([
    'folio', 'user_id', 'sucursal_id', 'capturado_por', 'vendedor_id', 'forma_pago', 'tipo_entrega',
    'tipo_comprobante', 'estado_pago_id', 'estado_envio_id', 'subtotal', 'descuento', 'iva', 'total',
    'direccion_envio_id', 'datos_facturacion_id', 'direccion_envio', 'datos_facturacion',
    'referencia_pago_url', 'notas', 'canal', 'datos_legado', 'clave_idempotencia',
])]
#[UseFactory(PedidoFactory::class)]
class Pedido extends Model
{
    /** @use HasFactory<PedidoFactory> */
    use HasFactory, LogsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tipo_entrega' => 'recogida',
        'tipo_comprobante' => 'factura',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo_entrega' => TipoEntrega::class,
            'tipo_comprobante' => TipoComprobante::class,
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'iva' => 'decimal:2',
            'total' => 'decimal:2',
            'direccion_envio' => 'array',
            'datos_facturacion' => 'array',
            'datos_legado' => 'array',
        ];
    }

    /**
     * El cliente que compra.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function capturadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'capturado_por');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendedor_id');
    }

    /**
     * @return BelongsTo<EstadoPago, $this>
     */
    public function estadoPago(): BelongsTo
    {
        return $this->belongsTo(EstadoPago::class);
    }

    /**
     * @return BelongsTo<EstadoEnvio, $this>
     */
    public function estadoEnvio(): BelongsTo
    {
        return $this->belongsTo(EstadoEnvio::class);
    }

    /**
     * @return BelongsTo<DireccionEnvio, $this>
     */
    public function direccionEnvio(): BelongsTo
    {
        return $this->belongsTo(DireccionEnvio::class);
    }

    /**
     * @return BelongsTo<DatosFacturacion, $this>
     */
    public function datosFacturacion(): BelongsTo
    {
        return $this->belongsTo(DatosFacturacion::class);
    }

    /**
     * @return HasMany<PedidoLinea, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(PedidoLinea::class);
    }

    /**
     * @return HasOne<Calificacion, $this>
     */
    public function calificacion(): HasOne
    {
        return $this->hasOne(Calificacion::class);
    }

    /**
     * @return HasOne<SolicitudFactura, $this>
     */
    public function solicitudFactura(): HasOne
    {
        return $this->hasOne(SolicitudFactura::class);
    }

    /**
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('pedidos')
            ->logOnly(['estado_pago_id', 'estado_envio_id', 'tipo_entrega', 'tipo_comprobante', 'notas'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
