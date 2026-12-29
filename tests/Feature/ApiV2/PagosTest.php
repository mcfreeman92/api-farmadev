<?php

use App\Modules\Pagos\Pago;
use App\Modules\Pedidos\Crear\CrearPedido;
use App\Modules\Pedidos\Crear\SolicitudPedido;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\TipoComprobante;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config([
        'farmadev.precios.incluyen_iva' => true,
        'farmadev.pasarelas' => ['openpay', 'paypal', 'transferencia'],
        'farmadev.api_v2.url_pago_terminado' => 'https://tienda.example.com/pago',
        'services.openpay.merchant_id' => 'm1',
        'services.openpay.llave_privada' => 'sk',
        'services.paypal.client_id' => 'id',
        'services.paypal.secret' => 'secreto',
    ]);
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = clienteAprobado($this->sucursal);
    $this->pedido = app(CrearPedido::class)(new SolicitudPedido(
        $this->cliente,
        [productoEn($this->sucursal, precio: 116)->id => 1],
        tipoComprobante: TipoComprobante::Ticket,
        canal: 'v2',
    ));
    Sanctum::actingAs($this->cliente);
});

function pagar(string $clave, array $datos)
{
    return test()->withHeader('Idempotency-Key', $clave)->postJson('/api/v2/pedidos/'.test()->pedido->folio.'/pagos', $datos);
}

it('cobra con tarjeta el total del pedido una sola vez por clave', function () {
    Http::fake(['*/m1/charges' => Http::response(['id' => 'tr1', 'status' => 'completed', 'amount' => 116.0])]);
    $tarjeta = ['pasarela' => 'openpay', 'token_tarjeta' => 'tok', 'device_session_id' => 'dev'];

    pagar('p1', $tarjeta)->assertCreated()->assertJsonPath('estado', 'aprobado')->assertJsonPath('monto', '116.00');
    pagar('p1', $tarjeta)->assertCreated()->assertJsonPath('estado', 'aprobado');
    pagar('p2', $tarjeta)->assertStatus(409)->assertJsonPath('codigo', 'ya-pagado');

    Http::assertSentCount(1);
    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pagado');
});

it('pide 3D Secure y confirma al volver del banco', function () {
    Http::fake([
        '*/m1/charges' => Http::response(['id' => 'tr2', 'status' => 'charge_pending', 'amount' => 116.0, 'payment_method' => ['url' => 'https://banco.example.com/3ds']]),
        '*/m1/charges/tr2' => Http::response(['id' => 'tr2', 'status' => 'completed', 'amount' => 116.0]),
    ]);

    $intento = pagar('p1', ['pasarela' => 'openpay', 'token_tarjeta' => 'tok', 'device_session_id' => 'dev'])
        ->assertCreated()
        ->assertJsonPath('estado', 'requiere_accion')
        ->assertJsonPath('url_redireccion', 'https://banco.example.com/3ds')
        ->json();

    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pendiente');
    Http::assertSent(fn ($p) => str_ends_with($p->url(), '/m1/charges') && str_starts_with((string) $p['redirect_url'], 'https://tienda.example.com/pago?pedido='));

    $this->postJson("/api/v2/pedidos/{$this->pedido->folio}/pagos/{$intento['id']}/confirmar")
        ->assertOk()->assertJsonPath('estado', 'aprobado');

    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pagado');
});

it('deja intentar con otra tarjeta si el banco rechaza', function () {
    Http::fake(['*/m1/charges' => Http::sequence()
        ->push(['error_code' => 3001], 402)
        ->push(['id' => 'tr3', 'status' => 'completed', 'amount' => 116.0])]);
    $tarjeta = ['pasarela' => 'openpay', 'token_tarjeta' => 'tok', 'device_session_id' => 'dev'];

    pagar('p1', $tarjeta)->assertCreated()->assertJsonPath('estado', 'rechazado')->assertJsonPath('mensaje', 'Tu tarjeta fue rechazada. Intenta con otra.');
    expect($this->pedido->fresh()->estadoPago->clave)->toBe('rechazado');

    pagar('p2', $tarjeta)->assertCreated()->assertJsonPath('estado', 'aprobado');
    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pagado');
    Http::assertSent(fn ($p) => ($p['order_id'] ?? null) === $this->pedido->folio.'-2');
});

it('no da por rechazado un pago si el banco no respondió', function () {
    Http::fake(['*/m1/charges' => Http::response('', 503)]);

    pagar('p1', ['pasarela' => 'openpay', 'token_tarjeta' => 'tok', 'device_session_id' => 'dev'])
        ->assertStatus(502)->assertJsonPath('codigo', 'openpay-no-responde');

    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pendiente')->and(Pago::count())->toBe(0);
});

it('crea la orden de PayPal en el servidor y la captura al volver', function () {
    Http::fake([
        '*/v1/oauth2/token' => Http::response(['access_token' => 't']),
        '*/v2/checkout/orders' => Http::response(['id' => 'ORD1', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.paypal.com/checkoutnow?token=ORD1']]], 201),
        '*/v2/checkout/orders/ORD1/capture' => Http::response(['id' => 'ORD1', 'status' => 'COMPLETED', 'purchase_units' => [
            ['payments' => ['captures' => [['status' => 'COMPLETED', 'amount' => ['currency_code' => 'MXN', 'value' => '116.00']]]]],
        ]], 201),
    ]);

    $intento = pagar('p1', ['pasarela' => 'paypal'])
        ->assertCreated()
        ->assertJsonPath('estado', 'requiere_accion')
        ->assertJsonPath('url_redireccion', 'https://www.paypal.com/checkoutnow?token=ORD1')
        ->json();

    Http::assertSent(fn ($p) => str_ends_with($p->url(), '/v2/checkout/orders') && $p['purchase_units'][0]['amount']['value'] === '116.00');

    $this->postJson("/api/v2/pedidos/{$this->pedido->folio}/pagos/{$intento['id']}/confirmar")->assertOk()->assertJsonPath('estado', 'aprobado');
    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pagado');
});

it('da los datos para transferir y deja el pedido pendiente', function () {
    config(['farmadev.transferencia' => ['banco' => 'Banco X', 'beneficiario' => 'Farmacia', 'clabe' => '000000000000000000']]);

    pagar('p1', ['pasarela' => 'transferencia'])
        ->assertCreated()
        ->assertJsonPath('estado', 'pendiente')
        ->assertJsonPath('referencia_transferencia.banco', 'Banco X')
        ->assertJsonPath('referencia_transferencia.referencia', $this->pedido->folio);

    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pendiente');
});

it('valida la pasarela y que el pedido sea del cliente', function () {
    config(['farmadev.pasarelas' => ['transferencia']]);

    pagar('p1', ['pasarela' => 'openpay'])->assertStatus(422);
    pagar('p1', ['pasarela' => 'transferencia'])->assertCreated();

    Sanctum::actingAs(clienteAprobado($this->sucursal));
    pagar('p3', ['pasarela' => 'transferencia'])->assertNotFound();
    expect(Pedido::count())->toBe(1);
});

it('no cuenta las demás peticiones contra el límite de pagos', function () {
    foreach (range(1, 15) as $vuelta) {
        $this->getJson('/api/v2/pedidos')->assertOk();
    }

    pagar('p1', ['pasarela' => 'transferencia'])->assertCreated();
});
