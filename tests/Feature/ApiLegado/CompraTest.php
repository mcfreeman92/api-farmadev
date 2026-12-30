<?php

use App\Models\User;
use App\Modules\Clientes\DireccionEnvio;
use App\Modules\Pagos\Pago;
use App\Modules\Pedidos\Notificaciones\NuevoPedido;
use App\Modules\Pedidos\Notificaciones\PedidoRegistrado;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\Reglas\ReglaCompra;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true, 'farmadev.pasarelas' => ['paypal', 'openpay', 'transferencia']]);
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = clienteAprobado($this->sucursal);
    Sanctum::actingAs($this->cliente);
});

it('crea el pedido con los totales del motor de precios y estado pendiente', function () {
    Notification::fake();
    $admin = User::factory()->administrador()->create();
    $producto = productoEn($this->sucursal, precio: 116);
    Promocion::factory()->volumen(3, 10)->create(['producto_id' => $producto->id]);

    $this->postJson('/api/compra', [
        'products' => [['id' => $producto->id, 'cant' => 4]],
        'tipo_pago' => 'Transferencia',
        'tipo_envio' => 'Recogida',
        'tipo_comprobante' => 'Factura',
        'status_pago' => 'Pagado',
    ])
        ->assertOk()
        ->assertJsonPath('msg', 'Compra Almacenada')
        ->assertJsonStructure(['msg', 'id_compra']);

    $pedido = Pedido::with('lineas', 'estadoPago')->sole();
    expect((float) $pedido->total)->toBe(429.2)
        ->and($pedido->estadoPago->clave)->toBe('pendiente')
        ->and($pedido->lineas->sole()->etiqueta_promocion)->toBe('Por 3 Piezas 10% de Descuento')
        ->and((float) $pedido->lineas->sole()->precio_unitario)->toBe(100.0);

    Notification::assertSentTo($this->cliente, PedidoRegistrado::class);
    Notification::assertSentTo($admin, NuevoPedido::class);

    $this->getJson("/api/compra/{$pedido->id}")
        ->assertJsonPath('data.status_pago', 'Pendiente')
        ->assertJsonPath('data.tipo_pago', 'Transferencia')
        ->assertJsonPath('data.total', 429.2);
});

it('rechaza productos sin precio en la sucursal y avisa cuáles', function () {
    $sinPrecio = productoEn($this->sucursal);
    Precio::where('producto_id', $sinPrecio->id)->update(['precio' => null]);

    $this->postJson('/api/compra', ['products' => [['id' => $sinPrecio->id, 'cant' => 1]]])
        ->assertStatus(422)
        ->assertJsonPath('code', 'sin-precio')
        ->assertJsonPath('productos', [$sinPrecio->id]);

    expect(Pedido::count())->toBe(0);
});

it('respeta la compra mínima, la existencia y la venta máxima diaria', function () {
    ReglaCompra::create(['nombre' => 'Compra mínima', 'tipo' => 'min_monto', 'valor' => 1000]);
    $producto = productoEn($this->sucursal, precio: 116, existencia: 5, producto: ['venta_maxima_diaria' => 3]);

    $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 1]]])
        ->assertStatus(422)->assertJsonPath('code', 'compra-minima');

    ReglaCompra::query()->delete();

    $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 6]]])
        ->assertStatus(422)->assertJsonPath('code', 'sin-existencia');

    $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 2]]])->assertOk();
    $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 2]]])
        ->assertStatus(422)->assertJsonPath('code', 'limite-diario');
});

it('no deja usar direcciones de otro cliente', function () {
    $ajena = DireccionEnvio::factory()->for(clienteAprobado())->create();
    $producto = productoEn($this->sucursal);

    $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 1]], 'shipping_address' => $ajena->id])
        ->assertStatus(422)->assertJsonPath('code', 'direccion-invalida');
});

it('guarda la copia de la dirección y el texto de entrega del front', function () {
    $direccion = DireccionEnvio::factory()->for($this->cliente)->create(['calle' => 'Reforma']);
    $producto = productoEn($this->sucursal);

    $this->postJson('/api/compra', [
        'products' => [['id' => $producto->id, 'cant' => 1]],
        'shipping_address' => $direccion->id,
        'tipo_envio' => 'Recibe',
    ])->assertOk();

    $pedido = Pedido::sole();
    expect($pedido->direccion_envio['calle'])->toBe('Reforma')
        ->and($pedido->tipo_entrega->value)->toBe('envio');

    $this->getJson('/api/compra')->assertJsonPath('data.0.tipo_envio', 'Recibe')->assertJsonPath('data.0.dir_envio.calle', 'Reforma');
});

it('da por pagado un pedido de PayPal solo si PayPal lo confirma con el monto completo', function () {
    config(['services.paypal.client_id' => 'id', 'services.paypal.secret' => 'secreto']);
    $producto = productoEn($this->sucursal, precio: 116);
    Http::fake([
        '*/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
        '*/v2/checkout/orders/ORDEN-OK' => Http::response(['id' => 'ORDEN-OK', 'status' => 'COMPLETED', 'purchase_units' => [
            ['payments' => ['captures' => [['status' => 'COMPLETED', 'amount' => ['currency_code' => 'MXN', 'value' => '116.00']]]]],
        ]]),
        '*/v2/checkout/orders/ORDEN-CORTA' => Http::response(['id' => 'ORDEN-CORTA', 'status' => 'COMPLETED', 'purchase_units' => [
            ['payments' => ['captures' => [['status' => 'COMPLETED', 'amount' => ['currency_code' => 'MXN', 'value' => '1.00']]]]],
        ]]),
    ]);

    $pagado = $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 1]], 'tipo_pago' => 'PayPal', 'cod_compra' => 'ORDEN-OK'])
        ->assertOk()->json('id_compra');
    $corto = $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 1]], 'tipo_pago' => 'PayPal', 'cod_compra' => 'ORDEN-CORTA'])
        ->assertOk()->json('id_compra');
    $repetido = $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 1]], 'tipo_pago' => 'PayPal', 'cod_compra' => 'ORDEN-OK'])
        ->assertOk()->json('id_compra');

    expect(Pedido::find($pagado)->estadoPago->clave)->toBe('pagado')
        ->and(Pedido::find($pagado)->folio)->toBe('ORDEN-OK')
        ->and(Pedido::find($corto)->estadoPago->clave)->toBe('pendiente')
        ->and(Pedido::find($repetido)->estadoPago->clave)->toBe('pendiente')
        ->and(Pago::where('referencia_externa', 'ORDEN-OK')->count())->toBe(1);
});

it('cobra con OpenPay el total del servidor y maneja 3D Secure', function () {
    config(['services.openpay.merchant_id' => 'm1', 'services.openpay.llave_privada' => 'sk', 'services.openpay.url_retorno' => 'https://tienda.example.com/pago']);
    $producto = productoEn($this->sucursal, precio: 116);
    Http::fake([
        '*/m1/charges' => Http::sequence()
            ->push(['id' => 'tr1', 'status' => 'completed', 'amount' => 116.00])
            ->push(['id' => 'tr2', 'status' => 'charge_pending', 'amount' => 116.00, 'payment_method' => ['url' => 'https://banco.example.com/3ds']])
            ->push(['error_code' => 3001, 'description' => 'declined'], 402),
        '*/m1/charges/tr2' => Http::response(['id' => 'tr2', 'status' => 'completed', 'amount' => 116.00]),
    ]);
    $base = [
        'token_id' => 'tok', 'device_session_id' => 'dev', 'paymentMethod' => 'Tarjeta',
        'products' => [['id' => $producto->id, 'cant' => 1]], 'tipo_envio' => 'Acude', 'tipo_comprobante' => 'Ticket',
    ];

    $this->postJson('/api/compra/payment/openpay', [...$base, 'amount' => 50])
        ->assertStatus(409)->assertJsonPath('code', 'total-cambio')->assertJsonPath('total', 116);

    $this->postJson('/api/compra/payment/openpay', [...$base, 'amount' => 116])
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('transaction_id', 'tr1');

    $tresDs = $this->postJson('/api/compra/payment/openpay', [...$base, 'amount' => 116])
        ->assertOk()->assertJsonPath('needs_3ds', true)->assertJsonPath('redirect_url', 'https://banco.example.com/3ds');

    $this->postJson('/api/compra/payment/openpay', [...$base, 'amount' => 116])
        ->assertStatus(400)->assertJsonPath('success', false)->assertJsonPath('msg', 'Tu tarjeta fue rechazada. Intenta con otra.');

    expect(Pedido::find($tresDs->json('id_compra'))->estadoPago->clave)->toBe('pendiente');

    $this->getJson('/api/compra/payment/verify-3ds/tr2')
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('msg', 'Pago confirmado exitosamente');

    expect(Pedido::find($tresDs->json('id_compra'))->estadoPago->clave)->toBe('pagado')
        ->and(Pedido::whereHas('estadoPago', fn ($q) => $q->where('clave', 'rechazado'))->count())->toBe(1);

    Http::assertSent(fn ($peticion) => str_ends_with($peticion->url(), '/m1/charges') && $peticion['amount'] === 116.0);
});

it('crea pedidos por transferencia pendientes de pago', function () {
    $producto = productoEn($this->sucursal, precio: 116);

    $this->postJson('/api/compra/payment/transfer', [
        'amount' => 116, 'paymentMethod' => 'Transferencia', 'products' => [['id' => $producto->id, 'cant' => 1]],
        'tipo_envio' => 'Acude', 'tipo_comprobante' => 'Factura',
    ])->assertOk()->assertJsonPath('msg', 'Compra Almacenada');

    expect(Pedido::sole()->forma_pago)->toBe('transferencia');
});

it('solo da la configuración pública de OpenPay', function () {
    $this->getJson('/api/openpay-config')->assertStatus(500)->assertExactJson(['error' => 'Configuración de pago no disponible']);

    config(['services.openpay.merchant_id' => 'm1', 'services.openpay.llave_privada' => 'sk-secreta', 'services.openpay.llave_publica' => 'pk']);

    $respuesta = $this->getJson('/api/openpay-config')->assertOk()->assertJsonPath('public_key', 'pk');
    expect($respuesta->getContent())->not->toContain('sk-secreta');
});

it('no deja editar ni cancelar pedidos desde la API', function () {
    $this->putJson('/api/compra/1', [])->assertStatus(403);
    $this->deleteJson('/api/compra/1')->assertStatus(403);
});
