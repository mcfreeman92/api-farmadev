<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\PedidoLinea;
use App\Modules\Pedidos\TipoComprobante;
use App\Modules\Pedidos\TipoEntrega;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pedido como CompraRes. Los importes salen de lo guardado en el pedido al
 * comprar; no se recalculan con los precios de hoy.
 *
 * @mixin Pedido
 */
class PedidoRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Pedido $pedido */
        $pedido = $this->resource;
        $pedido->loadMissing(['lineas.producto', 'sucursal', 'estadoPago', 'estadoEnvio']);

        return [
            'id' => $pedido->id,
            'cod_compra' => $pedido->folio,
            'user_id' => $pedido->user_id,
            'sucursal_id' => $pedido->sucursal_id,
            'capturado_por' => $pedido->capturado_por,
            'sucursal' => $pedido->sucursal?->nombre,
            'total' => (float) $pedido->total,
            'subtotal' => (float) $pedido->subtotal,
            'total_iva' => (float) $pedido->iva,
            'total_discount' => (float) $pedido->descuento,
            'tipo_pago' => $pedido->datos_legado['tipo_pago'] ?? $pedido->forma_pago,
            'tipo_comprobante' => $pedido->datos_legado['tipo_comprobante'] ?? ($pedido->tipo_comprobante === TipoComprobante::Factura ? 'Factura' : 'Ticket'),
            'tipo_envio' => $pedido->datos_legado['tipo_envio'] ?? ($pedido->tipo_entrega === TipoEntrega::Recogida ? 'Recogida' : 'Envio'),
            'status_pago' => $pedido->estadoPago?->nombre,
            'status_envio' => $pedido->estadoEnvio?->nombre,
            'productos' => $pedido->lineas->map(fn (PedidoLinea $linea) => $this->linea($pedido, $linea))->values(),
            'amount_save' => (float) $pedido->descuento,
            'dir_envio' => $pedido->direccion_envio === null ? null : [
                'id' => $pedido->direccion_envio_id,
                ...DireccionRecurso::campos($pedido->direccion_envio),
            ],
            'dir_fact' => $pedido->datos_facturacion === null ? null : [
                'id' => $pedido->datos_facturacion_id,
                ...FacturacionRecurso::campos($pedido->datos_facturacion),
            ],
            'created_at' => $pedido->created_at,
            'updated_at' => $pedido->updated_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function linea(Pedido $pedido, PedidoLinea $linea): array
    {
        $cantidad = max(1, $linea->cantidad);
        $promocion = $linea->promocion ?? [];

        return [
            'id' => $linea->id,
            'compra_id' => $pedido->id,
            'product_id' => $linea->producto_id,
            'name' => $linea->nombre,
            'sku' => $linea->sku,
            'slug' => $linea->producto?->slug,
            'img_main' => Archivos::url($linea->producto?->imagen, asset('img/sin-producto.svg')),
            'laboratorio_text' => $linea->laboratorio,
            'cant' => $linea->cantidad,
            'old_price' => (float) $linea->precio_unitario,
            'price' => round((float) $linea->subtotal / $cantidad, 2),
            'iva' => (float) $linea->iva_tasa,
            'discount' => $promocion['descuento'] ?? null,
            'min_quantity' => $promocion['cantidad_minima'] ?? null,
            'total_pieces' => $promocion['piezas_lleva'] ?? null,
            'pieces_to_pay' => $promocion['piezas_paga'] ?? null,
            'promocion' => $linea->etiqueta_promocion,
            'all_sale' => (float) $linea->total,
            'all_sale_sin_iva' => (float) $linea->subtotal,
            'all_sale_con_iva' => (float) $linea->total,
            'iva_amount' => (float) $linea->iva,
            'discount_amount' => (float) $linea->descuento,
            'created_at' => $linea->created_at,
            'updated_at' => $linea->updated_at,
        ];
    }
}
