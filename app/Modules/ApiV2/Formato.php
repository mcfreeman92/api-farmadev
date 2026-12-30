<?php

namespace App\Modules\ApiV2;

use App\Models\User;
use App\Modules\ApiLegado\ContextoCliente;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Producto;
use App\Modules\Pedidos\Crear\ErrorDePedido;
use App\Modules\Pedidos\Crear\RenglonRevisado;
use App\Modules\Pedidos\Crear\Revision;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\PedidoLinea;
use App\Modules\Precios\MotorPrecios;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;
use App\Support\Archivos;

/**
 * Forma de las respuestas de la API v2 (docs/api-v2.yaml).
 */
final class Formato
{
    public function __construct(
        private readonly MotorPrecios $motor,
        private readonly ContextoCliente $contexto,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function usuario(User $usuario): array
    {
        $usuario->loadMissing(['roles', 'cliente', 'sucursal']);
        $cliente = $usuario->cliente;

        return [
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'correo' => $usuario->email,
            'avatar_url' => Archivos::url($usuario->avatar),
            'sucursal' => $usuario->sucursal === null ? null : ['id' => $usuario->sucursal->id, 'nombre' => $usuario->sucursal->nombre],
            'cliente' => $cliente === null ? null : [
                'numero' => $cliente->numero,
                'apellidos' => $cliente->apellidos,
                'nombre_farmacia' => $cliente->nombre_farmacia,
                'estado' => $cliente->estado->value,
            ],
            'roles' => $usuario->roles->pluck('name')->values()->all(),
            'puede_comprar' => $usuario->puedeComprar(),
            'permisos' => $usuario->getAllPermissions()->pluck('name')->sort()->values()->all(),
        ];
    }

    /**
     * Producto con el precio y la promoción anunciada en la sucursal del
     * cliente. Espera las relaciones de ConsultaCatalogo::relacionesCortas().
     *
     * @return array<string, mixed>
     */
    public function producto(Producto $producto): array
    {
        $precio = $producto->precioEnSucursal;
        $conPrecio = $precio instanceof Precio && $precio->precio !== null;
        $promocion = $conPrecio ? $this->motor->promocionAnunciada($producto->promociones) : null;
        $lista = $conPrecio ? $this->motor->cotizar($producto, $precio, 1, collect())->precioUnitarioConIva : null;
        $final = $conPrecio ? $this->motor->cotizar($producto, $precio, 1, $producto->promociones)->total : null;

        return [
            'id' => $producto->id,
            'sku' => $producto->sku,
            'slug' => $producto->slug,
            'nombre' => $producto->nombre,
            'descripcion_corta' => $producto->descripcion_corta,
            'imagen_url' => Archivos::url($producto->imagen, asset('img/sin-producto.svg')),
            'laboratorio' => $producto->laboratorio?->nombre,
            'categorias' => $producto->categorias->map(fn (Categoria $c) => ['id' => $c->id, 'nombre' => $c->nombre])->values()->all(),
            'principios_activos' => $producto->principiosActivos->pluck('nombre')->values()->all(),
            'precio' => $conPrecio ? [
                'lista_con_iva' => Importe::de($lista),
                'final_con_iva' => Importe::de($final),
                'iva_tasa' => Importe::de($producto->iva_tasa),
            ] : null,
            'promocion' => $promocion === null ? null : $this->promocion($promocion),
            'existencia' => max(0, $precio->existencia ?? 0),
            'venta_maxima_diaria' => $producto->venta_maxima_diaria,
            'favorito' => $this->contexto->esFavorito($producto->id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function promocion(Promocion $promocion): array
    {
        return [
            'id' => $promocion->id,
            'tipo' => match ($promocion->tipo) {
                TipoPromocion::Normal => 'normal',
                TipoPromocion::Volumen => 'volumen',
                TipoPromocion::AxB => 'axb',
            },
            'etiqueta' => $this->motor->etiqueta($promocion),
            'descuento' => $promocion->tipo === TipoPromocion::AxB ? null : Importe::de($promocion->descuento),
            'cantidad_minima' => $promocion->tipo === TipoPromocion::Volumen ? $promocion->cantidad_minima : null,
            'piezas_lleva' => $promocion->piezas_lleva,
            'piezas_paga' => $promocion->piezas_paga,
            'termina_el' => $promocion->termina_el->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function renglon(RenglonRevisado $renglon): array
    {
        $cotizacion = $renglon->cotizacion;

        return [
            'producto' => $this->producto($renglon->producto),
            'cantidad' => $renglon->cantidad,
            'subtotal' => Importe::de($cotizacion?->subtotal),
            'descuento' => Importe::de($cotizacion?->descuento),
            'iva' => Importe::de($cotizacion?->iva),
            'total' => Importe::de($cotizacion?->total),
            'problema' => $renglon->problema === null ? null : Problema::dePedido($renglon->problema),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function cotizacion(Revision $revision): array
    {
        return [
            'renglones' => array_map($this->renglon(...), $revision->renglones),
            'totales' => Importe::totales($revision->totales()),
            'compra_minima' => Importe::de($revision->compraMinima),
            'se_puede_comprar' => $revision->sePuedeComprar(),
            'problemas' => array_map(fn (ErrorDePedido $e) => Problema::dePedido($e), $revision->problemas),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pedido(Pedido $pedido): array
    {
        $pedido->loadMissing(['lineas', 'sucursal', 'estadoPago', 'estadoEnvio', 'calificacion', 'solicitudFactura']);
        $factura = $pedido->solicitudFactura;

        return [
            'folio' => $pedido->folio,
            'creado_en' => $pedido->created_at?->toIso8601String(),
            'sucursal' => $pedido->sucursal->nombre ?? null,
            'estado_pago' => ['clave' => $pedido->estadoPago->clave ?? null, 'nombre' => $pedido->estadoPago->nombre ?? null],
            'estado_envio' => ['clave' => $pedido->estadoEnvio->clave ?? null, 'nombre' => $pedido->estadoEnvio->nombre ?? null],
            'tipo_entrega' => $pedido->tipo_entrega->value,
            'tipo_comprobante' => $pedido->tipo_comprobante->value,
            'forma_pago' => $pedido->forma_pago,
            'renglones' => $pedido->lineas->map(fn (PedidoLinea $linea) => [
                'producto' => [
                    'id' => $linea->producto_id,
                    'sku' => $linea->sku,
                    'nombre' => $linea->nombre,
                    'laboratorio' => $linea->laboratorio,
                ],
                'cantidad' => $linea->cantidad,
                'precio_unitario_con_iva' => Importe::de((float) $linea->precio_unitario * (1 + (float) $linea->iva_tasa / 100)),
                'promocion' => $linea->etiqueta_promocion,
                'subtotal' => Importe::de($linea->subtotal),
                'descuento' => Importe::de($linea->descuento),
                'iva' => Importe::de($linea->iva),
                'total' => Importe::de($linea->total),
            ])->values()->all(),
            'totales' => Importe::totales([
                'subtotal' => $pedido->subtotal,
                'descuento' => $pedido->descuento,
                'iva' => $pedido->iva,
                'total' => $pedido->total,
            ]),
            'direccion_envio' => $pedido->direccion_envio,
            'datos_facturacion' => $pedido->datos_facturacion,
            'pdf_url' => url('/api/v2/pedidos/'.rawurlencode($pedido->folio).'/pdf'),
            'calificacion' => $pedido->calificacion ? [
                'estrellas' => $pedido->calificacion->estrellas,
                'comentario' => $pedido->calificacion->comentario,
                'respuesta' => $pedido->calificacion->respuesta,
            ] : null,
            'factura' => $factura ? [
                'estado' => $factura->estado,
                'folio_fiscal' => $factura->folio_fiscal,
                'respuesta' => $factura->respuesta,
                'pdf_url' => $factura->archivo_pdf ? url('/api/v2/pedidos/'.rawurlencode($pedido->folio).'/factura/pdf') : null,
                'xml_url' => $factura->archivo_xml ? url('/api/v2/pedidos/'.rawurlencode($pedido->folio).'/factura/xml') : null,
            ] : null,
        ];
    }
}
