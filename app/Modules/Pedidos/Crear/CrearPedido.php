<?php

namespace App\Modules\Pedidos\Crear;

use App\Models\User;
use App\Modules\Clientes\DatosFacturacion;
use App\Modules\Clientes\DireccionEnvio;
use App\Modules\Pedidos\EstadoEnvio;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Eventos\PedidoCreado;
use App\Modules\Pedidos\Pedido;
use App\Modules\Precios\TipoPromocion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crea un pedido en una transacción con los totales del motor de precios
 * guardados por línea. El estado de pago empieza en pendiente: solo la
 * pasarela o el panel lo cambian.
 */
final class CrearPedido
{
    public function __construct(private readonly RevisarPedido $revisar) {}

    /**
     * @throws ErrorDePedido
     */
    public function __invoke(SolicitudPedido $solicitud): Pedido
    {
        if ($solicitud->claveIdempotencia !== null) {
            $previo = Pedido::query()
                ->where('user_id', $solicitud->cliente->id)
                ->where('clave_idempotencia', $solicitud->claveIdempotencia)
                ->first();

            if ($previo instanceof Pedido) {
                return $previo;
            }
        }

        $pedido = DB::transaction(function () use ($solicitud) {
            $cliente = $solicitud->cliente;
            // Dos pedidos a la vez del mismo cliente se revisan uno tras otro:
            // si no, cada uno pasaría un límite que juntos rebasan.
            User::query()->whereKey($cliente->id)->lockForUpdate()->value('id');
            $renglones = ($this->revisar)($solicitud);
            $direccion = $solicitud->direccionEnvioId === null ? null : DireccionEnvio::query()->find($solicitud->direccionEnvioId);
            $facturacion = $solicitud->datosFacturacionId === null ? null : DatosFacturacion::query()->find($solicitud->datosFacturacionId);
            $suma = fn (string $campo) => round(array_sum(array_map(fn (Renglon $r) => $r->cotizacion->{$campo}, $renglones)), 2);

            $pedido = Pedido::query()->create([
                'folio' => $this->folio($solicitud->folio),
                'canal' => $solicitud->canal,
                'user_id' => $cliente->id,
                'sucursal_id' => $cliente->sucursal_id,
                'capturado_por' => $solicitud->capturadoPor->id ?? $cliente->id,
                'vendedor_id' => $this->vendedor($solicitud),
                'forma_pago' => $solicitud->formaPago,
                'tipo_entrega' => $solicitud->tipoEntrega,
                'tipo_comprobante' => $solicitud->tipoComprobante,
                'estado_pago_id' => EstadoPago::query()->where('clave', EstadoPago::PENDIENTE)->value('id'),
                'estado_envio_id' => EstadoEnvio::query()->where('clave', EstadoEnvio::PENDIENTE)->value('id'),
                'subtotal' => $suma('subtotal'),
                'descuento' => $suma('descuento'),
                'iva' => $suma('iva'),
                'total' => $suma('total'),
                'direccion_envio_id' => $direccion?->id,
                'datos_facturacion_id' => $facturacion?->id,
                'direccion_envio' => $direccion?->copia(),
                'datos_facturacion' => $facturacion?->copia(),
                'notas' => $solicitud->notas,
                'datos_legado' => $solicitud->datosLegado === [] ? null : $solicitud->datosLegado,
                'clave_idempotencia' => $solicitud->claveIdempotencia,
            ]);

            foreach ($renglones as $renglon) {
                $producto = $renglon->producto;
                $cotizacion = $renglon->cotizacion;
                $promocion = $cotizacion->promocion;

                $pedido->lineas()->create([
                    'producto_id' => $producto->id,
                    'sku' => $producto->sku,
                    'nombre' => $producto->nombre,
                    'laboratorio' => $producto->laboratorio?->nombre,
                    'cantidad' => $cotizacion->cantidad,
                    'precio_unitario' => $cotizacion->precioUnitario,
                    'iva_tasa' => $cotizacion->ivaTasa,
                    'subtotal' => $cotizacion->subtotal,
                    'descuento' => $cotizacion->descuento,
                    'iva' => $cotizacion->iva,
                    'total' => $cotizacion->total,
                    'costo_unitario' => $producto->costo,
                    'promocion_id' => $promocion?->id,
                    'etiqueta_promocion' => $cotizacion->etiqueta,
                    'promocion' => $promocion === null ? null : [
                        'tipo' => $promocion->tipo->value,
                        'nombre' => $promocion->nombre,
                        'descuento' => $promocion->tipo === TipoPromocion::AxB ? null : (float) $promocion->descuento,
                        'cantidad_minima' => $promocion->tipo === TipoPromocion::Volumen ? $promocion->cantidad_minima : null,
                        'piezas_lleva' => $promocion->piezas_lleva,
                        'piezas_paga' => $promocion->piezas_paga,
                        'jerarquia' => $promocion->jerarquia,
                    ],
                ]);
            }

            return $pedido;
        });

        PedidoCreado::dispatch($pedido);

        return $pedido;
    }

    /**
     * El vendedor asignado al cliente o, si no tiene, quien capturó el pedido
     * a su nombre.
     */
    private function vendedor(SolicitudPedido $solicitud): ?int
    {
        $asignado = $solicitud->cliente->cliente?->vendedor_id;
        $capturo = $solicitud->capturadoPor;

        if ($asignado !== null) {
            return $asignado;
        }

        return $capturo !== null && $capturo->id !== $solicitud->cliente->id ? $capturo->id : null;
    }

    /**
     * Usa el folio que manda el front si no está tomado (por ejemplo el
     * número de orden de PayPal); si no, genera uno.
     */
    private function folio(?string $propuesto): string
    {
        $propuesto = $propuesto === null ? null : Str::limit(trim($propuesto), 40, '');

        if ($propuesto !== null && $propuesto !== '' && ! Pedido::query()->where('folio', $propuesto)->exists()) {
            return $propuesto;
        }

        do {
            $folio = 'P'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (Pedido::query()->where('folio', $folio)->exists());

        return $folio;
    }
}
