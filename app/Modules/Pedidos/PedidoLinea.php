<?php

namespace App\Modules\Pedidos;

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Línea de pedido con sus totales guardados al comprar. Los datos del
 * producto (sku, nombre, laboratorio) son una copia: no cambian si después
 * cambia el catálogo.
 *
 * @property int $id
 * @property int $pedido_id
 * @property int|null $producto_id
 * @property string $sku
 * @property string $nombre
 * @property string|null $laboratorio
 * @property int $cantidad
 * @property string $precio_unitario
 * @property string $iva_tasa
 * @property string $subtotal
 * @property string $descuento
 * @property string $iva
 * @property string $total
 * @property string|null $costo_unitario
 * @property int|null $promocion_id
 * @property string|null $etiqueta_promocion
 * @property array<string, mixed>|null $promocion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('pedido_lineas')]
#[Fillable([
    'pedido_id', 'producto_id', 'sku', 'nombre', 'laboratorio', 'cantidad', 'precio_unitario',
    'iva_tasa', 'subtotal', 'descuento', 'iva', 'total', 'costo_unitario', 'promocion_id',
    'etiqueta_promocion', 'promocion',
])]
class PedidoLinea extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'precio_unitario' => 'decimal:2',
            'iva_tasa' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'iva' => 'decimal:2',
            'total' => 'decimal:2',
            'costo_unitario' => 'decimal:2',
            'promocion' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Promocion, $this>
     */
    public function promocionAplicada(): BelongsTo
    {
        return $this->belongsTo(Promocion::class, 'promocion_id');
    }
}
