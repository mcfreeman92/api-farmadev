<?php

namespace App\Modules\Pedidos\Reglas;

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $nombre
 * @property TipoRegla $tipo
 * @property string $valor
 * @property Periodo $periodo
 * @property bool $sumar_productos
 * @property int|null $sucursal_id
 * @property Carbon|null $inicia_el
 * @property Carbon|null $termina_el
 * @property string|null $mensaje
 * @property bool $activa
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Producto> $productos
 * @property-read Collection<int, User> $clientes
 */
#[Table('reglas_compra')]
#[Fillable(['nombre', 'tipo', 'valor', 'periodo', 'sumar_productos', 'sucursal_id', 'inicia_el', 'termina_el', 'mensaje', 'activa'])]
class ReglaCompra extends Model
{
    use LogsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['periodo' => 'pedido', 'sumar_productos' => false, 'activa' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoRegla::class,
            'periodo' => Periodo::class,
            'valor' => 'decimal:2',
            'sumar_productos' => 'boolean',
            'activa' => 'boolean',
            'inicia_el' => 'date',
            'termina_el' => 'date',
        ];
    }

    /**
     * Vacío: aplica a todos los productos.
     *
     * @return BelongsToMany<Producto, $this>
     */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'regla_compra_producto', 'regla_compra_id', 'producto_id');
    }

    /**
     * Vacío: aplica a todos los clientes, a cada uno por su cuenta.
     *
     * @return BelongsToMany<User, $this>
     */
    public function clientes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'regla_compra_cliente', 'regla_compra_id', 'user_id');
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeVigentes(Builder $consulta): void
    {
        $hoy = now()->toDateString();

        $consulta->where('activa', true)
            ->where(fn (Builder $q) => $q->whereNull('inicia_el')->orWhereDate('inicia_el', '<=', $hoy))
            ->where(fn (Builder $q) => $q->whereNull('termina_el')->orWhereDate('termina_el', '>=', $hoy));
    }

    /**
     * La regla en una frase, para el panel.
     */
    public function resumen(): string
    {
        $entero = number_format((float) $this->valor);

        return match ($this->tipo) {
            TipoRegla::MinimoMonto => 'Al menos $'.number_format((float) $this->valor, 2).' por pedido',
            TipoRegla::MinimoPiezas => "Al menos {$entero} piezas por pedido".($this->sumar_productos ? ', sumadas' : ' de cada producto'),
            TipoRegla::MaximoPiezas => "Hasta {$entero} piezas {$this->periodo->etiqueta()}".($this->sumar_productos ? ', sumadas' : ' de cada producto'),
            TipoRegla::MaximoCompras => "Hasta {$entero} compras {$this->periodo->etiqueta()}".($this->sumar_productos ? ', en total' : ' de cada producto'),
        };
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('reglas-compra')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
