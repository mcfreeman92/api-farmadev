<?php

use App\Modules\Carrito\CarritoItem;
use App\Modules\Clientes\DatosFacturacion;
use App\Modules\Clientes\DireccionEnvio;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\Reglas\ReglaCompra;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sucursales\Sucursal;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true, 'farmadev.pasarelas' => ['openpay', 'paypal', 'transferencia']]);
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = clienteAprobado($this->sucursal);
    $this->facturacion = DatosFacturacion::factory()->for($this->cliente)->create();
    Sanctum::actingAs($this->cliente);
});

function checkout(array $extra = []): array
{
    return ['tipo_entrega' => 'recogida', 'tipo_comprobante' => 'factura', 'forma_pago' => 'openpay', 'datos_facturacion_id' => test()->facturacion->id, ...$extra];
}

it('fija cantidades en el carrito y ajusta a lo que se puede llevar', function () {
    $producto = productoEn($this->sucursal, precio: 116, existencia: 3);

    $this->putJson('/api/v2/carrito/renglones', ['producto_id' => $producto->id, 'cantidad' => 2])
        ->assertOk()
        ->assertJsonPath('renglones.0.cantidad', 2)
        ->assertJsonPath('totales.total', '232.00')
        ->assertJsonPath('avisos', []);

    $this->putJson('/api/v2/carrito/renglones', ['producto_id' => $producto->id, 'cantidad' => 9])
        ->assertOk()
        ->assertJsonPath('renglones.0.cantidad', 3)
        ->assertJsonPath('avisos.0.codigo', 'cantidad-ajustada');

    $this->putJson('/api/v2/carrito/renglones', ['producto_id' => $producto->id, 'cantidad' => 0])->assertJsonPath('renglones', []);

    $sinPrecio = productoEn($this->sucursal);
    Precio::where('producto_id', $sinPrecio->id)->update(['precio' => null]);
    $this->putJson('/api/v2/carrito/renglones', ['producto_id' => $sinPrecio->id, 'cantidad' => 1])
        ->assertStatus(422)->assertJsonPath('codigo', 'sin-precio');
});

it('cotiza mostrando todos los problemas a la vez', function () {
    ReglaCompra::create(['nombre' => 'Compra mínima', 'tipo' => 'min_monto', 'valor' => 5000]);
    $bien = productoEn($this->sucursal, precio: 116);
    $pocos = productoEn($this->sucursal, precio: 50, existencia: 1);
    $sinPrecio = productoEn($this->sucursal);
    CarritoItem::create(['user_id' => $this->cliente->id, 'producto_id' => $bien->id, 'cantidad' => 1]);
    CarritoItem::create(['user_id' => $this->cliente->id, 'producto_id' => $pocos->id, 'cantidad' => 4]);
    CarritoItem::create(['user_id' => $this->cliente->id, 'producto_id' => $sinPrecio->id, 'cantidad' => 1]);
    Precio::where('producto_id', $sinPrecio->id)->update(['precio' => null]);

    $respuesta = $this->postJson('/api/v2/checkout/cotizacion', checkout())->assertOk()
        ->assertJsonPath('se_puede_comprar', false)
        ->assertJsonPath('compra_minima', '5000.00');

    expect(collect($respuesta->json('problemas'))->pluck('codigo')->all())->toBe(['sin-precio', 'sin-existencia', 'compra-minima'])
        ->and(collect($respuesta->json('renglones'))->pluck('problema.codigo')->all())->toBe([null, 'sin-existencia', 'sin-precio']);
});

it('crea el pedido una sola vez por clave y vacía lo comprado del carrito', function () {
    $producto = productoEn($this->sucursal, precio: 116);
    Promocion::factory()->volumen(2, 10)->create(['producto_id' => $producto->id]);
    $this->putJson('/api/v2/carrito/renglones', ['producto_id' => $producto->id, 'cantidad' => 2]);

    $total = $this->postJson('/api/v2/checkout/cotizacion', checkout())->assertJsonPath('se_puede_comprar', true)->json('totales.total');
    expect($total)->toBe('208.80');

    $this->postJson('/api/v2/checkout/pedidos', [...checkout(), 'total_esperado' => $total])
        ->assertStatus(400)->assertJsonPath('codigo', 'idempotencia-requerida');

    $pedido = $this->withHeader('Idempotency-Key', 'compra-1')
        ->postJson('/api/v2/checkout/pedidos', [...checkout(), 'total_esperado' => $total])
        ->assertCreated()
        ->assertJsonPath('totales.total', '208.80')
        ->assertJsonPath('estado_pago.clave', 'pendiente')
        ->assertJsonPath('renglones.0.promocion', 'Por 2 Piezas 10% de Descuento')
        ->json();

    $this->withHeader('Idempotency-Key', 'compra-1')
        ->postJson('/api/v2/checkout/pedidos', [...checkout(), 'total_esperado' => $total])
        ->assertCreated()->assertJsonPath('folio', $pedido['folio']);

    expect(Pedido::count())->toBe(1)
        ->and(Pedido::sole()->canal)->toBe('v2')
        ->and(CarritoItem::count())->toBe(0);

    $this->getJson('/api/v2/pedidos')->assertJsonPath('datos.0.folio', $pedido['folio'])->assertJsonPath('paginacion.total', 1);
    $this->getJson('/api/v2/pedidos?estado_pago=pagado')->assertJsonPath('paginacion.total', 0);
    $this->getJson('/api/v2/pedidos/'.$pedido['folio'])->assertOk()->assertJsonPath('datos_facturacion.rfc', $this->facturacion->rfc);
    $this->get($pedido['pdf_url'])->assertOk()->assertHeader('content-type', 'application/pdf');

    Sanctum::actingAs(clienteAprobado($this->sucursal));
    $this->getJson('/api/v2/pedidos/'.$pedido['folio'])->assertNotFound();
});

it('responde 409 con la cotización nueva si el total cambió', function () {
    $producto = productoEn($this->sucursal, precio: 116);
    $this->putJson('/api/v2/carrito/renglones', ['producto_id' => $producto->id, 'cantidad' => 1]);
    Precio::where('producto_id', $producto->id)->update(['precio' => 150]);

    $this->withHeader('Idempotency-Key', 'k')
        ->postJson('/api/v2/checkout/pedidos', [...checkout(), 'total_esperado' => '116.00'])
        ->assertStatus(409)
        ->assertJsonPath('codigo', 'total-cambio')
        ->assertJsonPath('cotizacion.totales.total', '150.00');

    expect(Pedido::count())->toBe(0)->and(CarritoItem::count())->toBe(1);
});

it('exige dirección para envío y datos fiscales para factura, y solo las del cliente', function () {
    $producto = productoEn($this->sucursal);
    $this->putJson('/api/v2/carrito/renglones', ['producto_id' => $producto->id, 'cantidad' => 1]);

    $this->postJson('/api/v2/checkout/cotizacion', checkout(['tipo_entrega' => 'envio']))
        ->assertStatus(422)->assertJsonPath('codigo', 'datos-invalidos')->assertJsonStructure(['errores' => ['direccion_envio_id']]);
    $this->postJson('/api/v2/checkout/cotizacion', checkout(['datos_facturacion_id' => null]))
        ->assertStatus(422)->assertJsonStructure(['errores' => ['datos_facturacion_id']]);
    $this->postJson('/api/v2/checkout/cotizacion', checkout(['forma_pago' => 'efectivo']))->assertStatus(422);

    $ajena = DireccionEnvio::factory()->for(clienteAprobado())->create();
    $this->postJson('/api/v2/checkout/cotizacion', checkout(['tipo_entrega' => 'envio', 'direccion_envio_id' => $ajena->id]))
        ->assertOk()->assertJsonPath('problemas.0.codigo', 'direccion-invalida');
});
