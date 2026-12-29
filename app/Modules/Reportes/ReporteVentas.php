<?php

namespace App\Modules\Reportes;

use App\Models\User;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\PedidoLinea;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reporte de ventas en CSV (abre directo en Excel: UTF-8 con BOM). Un
 * renglón por pedido, o por producto vendido con `detalle`. Quien tiene
 * alcance de sucursal solo ve su sucursal.
 */
final class ReporteVentas
{
    private const POR_PEDIDO = [
        'Folio', 'Fecha', 'Sucursal', 'Cliente', 'Número de cliente', 'Vendedor', 'Canal', 'Forma de pago',
        'Estado de pago', 'Estado de envío', 'Entrega', 'Comprobante', 'Subtotal', 'Descuento', 'IVA', 'Total',
    ];

    private const POR_PRODUCTO = [
        'Folio', 'Fecha', 'Sucursal', 'Cliente', 'Estado de pago', 'SKU', 'Producto', 'Laboratorio', 'Cantidad',
        'Precio unitario sin IVA', 'Promoción', 'Subtotal', 'Descuento', 'IVA', 'Total',
    ];

    public function descargar(User $usuario, CarbonInterface $desde, CarbonInterface $hasta, ?int $sucursalId, bool $detalle): StreamedResponse
    {
        $consulta = $this->pedidos($usuario, $desde, $hasta, $sucursalId);
        $nombre = 'ventas-'.$desde->format('Ymd').'-'.$hasta->format('Ymd').($detalle ? '-productos' : '').'.csv';

        activity('reportes')->causedBy($usuario)->withProperties([
            'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(), 'sucursal' => $sucursalId, 'detalle' => $detalle,
        ])->log('Exportó el reporte de ventas');

        return response()->streamDownload(function () use ($consulta, $detalle) {
            $salida = fopen('php://output', 'wb');

            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $detalle ? self::POR_PRODUCTO : self::POR_PEDIDO, escape: '');

            $consulta->chunkById(500, function ($pedidos) use ($salida, $detalle) {
                foreach ($pedidos as $pedido) {
                    foreach ($detalle ? $this->filasPorProducto($pedido) : [$this->filaPorPedido($pedido)] as $fila) {
                        fputcsv($salida, array_map($this->seguro(...), $fila), escape: '');
                    }
                }
            });

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<Pedido>
     */
    public function pedidos(User $usuario, CarbonInterface $desde, CarbonInterface $hasta, ?int $sucursalId): Builder
    {
        $consulta = Pedido::query()
            ->with(['sucursal', 'user.cliente', 'vendedor', 'estadoPago', 'estadoEnvio', 'lineas'])
            ->whereBetween('created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->when($sucursalId !== null, fn (Builder $q) => $q->where('sucursal_id', $sucursalId));

        return $usuario->limitarASucursales($consulta);
    }

    /**
     * @return array<int, string|int|float|null>
     */
    private function filaPorPedido(Pedido $pedido): array
    {
        return [
            $pedido->folio,
            $pedido->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
            $pedido->sucursal->nombre ?? null,
            $pedido->user->name ?? null,
            $pedido->user->cliente->numero ?? null,
            $pedido->vendedor->name ?? null,
            $pedido->canal,
            $pedido->forma_pago,
            $pedido->estadoPago->nombre ?? null,
            $pedido->estadoEnvio->nombre ?? null,
            $pedido->tipo_entrega->etiqueta(),
            $pedido->tipo_comprobante->etiqueta(),
            $pedido->subtotal,
            $pedido->descuento,
            $pedido->iva,
            $pedido->total,
        ];
    }

    /**
     * @return array<int, array<int, string|int|float|null>>
     */
    private function filasPorProducto(Pedido $pedido): array
    {
        return $pedido->lineas->map(fn (PedidoLinea $linea) => [
            $pedido->folio,
            $pedido->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
            $pedido->sucursal->nombre ?? null,
            $pedido->user->name ?? null,
            $pedido->estadoPago->nombre ?? null,
            $linea->sku,
            $linea->nombre,
            $linea->laboratorio,
            $linea->cantidad,
            $linea->precio_unitario,
            $linea->etiqueta_promocion,
            $linea->subtotal,
            $linea->descuento,
            $linea->iva,
            $linea->total,
        ])->values()->all();
    }

    /**
     * Evita que Excel ejecute fórmulas escondidas en un nombre o una nota.
     */
    private function seguro(string|int|float|null $valor): string|int|float|null
    {
        return is_string($valor) && preg_match('/^[=+\-@\t\r]/', $valor) === 1 ? "'".$valor : $valor;
    }
}
