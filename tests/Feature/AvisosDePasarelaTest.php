<?php

use App\Modules\Pagos\EstadoTransaccion;
use App\Modules\Pagos\Pago;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\RegistrarPago;
use App\Modules\Pedidos\Crear\CrearPedido;
use App\Modules\Pedidos\Crear\SolicitudPedido;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'farmadev.precios.incluyen_iva' => true,
        'services.openpay.merchant_id' => 'm1',
        'services.openpay.llave_privada' => 'sk',
        'services.openpay.webhook_usuario' => 'openpay',
        'services.openpay.webhook_contrasena' => 'clave-larga',
        'services.paypal.client_id' => 'id',
        'services.paypal.secret' => 'secreto',
        'services.paypal.webhook_id' => 'WH1',
    ]);
    $sucursal = Sucursal::factory()->create();
    $this->pedido = app(CrearPedido::class)(new SolicitudPedido(clienteAprobado($sucursal), [productoEn($sucursal, precio: 116)->id => 1]));
});

it('rechaza avisos de OpenPay sin las credenciales del webhook', function () {
    $this->postJson('/api/webhook/openpay', ['type' => 'charge.succeeded', 'transaction' => ['id' => 'tr1']])->assertStatus(401);
    $this->withBasicAuth('openpay', 'otra')->postJson('/api/webhook/openpay', ['type' => 'charge.succeeded'])->assertStatus(401);
});

it('confirma con OpenPay antes de dar por pagado y procesa cada aviso una vez', function () {
    app(RegistrarPago::class)($this->pedido, Pasarela::OpenPay, 'tr1', EstadoTransaccion::Pendiente, 116.0);
    Http::fake(['*/m1/charges/tr1' => Http::sequence()
        ->push('', 503)
        ->push(['id' => 'tr1', 'status' => 'completed', 'amount' => 116.0])]);
    $aviso = ['type' => 'charge.succeeded', 'transaction' => ['id' => 'tr1', 'status' => 'completed', 'amount' => 999999]];

    $this->withBasicAuth('openpay', 'clave-larga')->postJson('/api/webhook/openpay', $aviso)->assertStatus(503);
    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pendiente');

    $this->withBasicAuth('openpay', 'clave-larga')->postJson('/api/webhook/openpay', $aviso)->assertOk();
    $this->withBasicAuth('openpay', 'clave-larga')->postJson('/api/webhook/openpay', $aviso)->assertOk();

    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pagado')
        ->and((float) Pago::sole()->monto)->toBe(116.0);
    Http::assertSentCount(2);
});

it('ignora avisos de PayPal sin firma válida', function () {
    Http::fake([
        '*/v1/oauth2/token' => Http::response(['access_token' => 't']),
        '*/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'FAILURE']),
    ]);

    $this->postJson('/api/callback-paypal', ['id' => 'E1', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['supplementary_data' => ['related_ids' => ['order_id' => 'ORD1']]]])
        ->assertStatus(400);
});

it('captura las órdenes de la v2 al aprobarse y marca pagado con la captura', function () {
    app(RegistrarPago::class)($this->pedido, Pasarela::PayPal, 'ORD1', EstadoTransaccion::Pendiente, 116.0);
    $completada = ['id' => 'ORD1', 'status' => 'COMPLETED', 'purchase_units' => [
        ['payments' => ['captures' => [['status' => 'COMPLETED', 'amount' => ['currency_code' => 'MXN', 'value' => '116.00']]]]],
    ]];
    Http::fake([
        '*/v1/oauth2/token' => Http::response(['access_token' => 't']),
        '*/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'SUCCESS']),
        '*/v2/checkout/orders/ORD1/capture' => Http::response($completada, 201),
        '*/v2/checkout/orders/ORD1' => Http::response($completada),
    ]);

    $this->postJson('/api/callback-paypal', ['id' => 'E1', 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => ['id' => 'ORD1']])->assertOk();
    Http::assertSent(fn ($p) => str_ends_with($p->url(), '/ORD1/capture'));

    $this->postJson('/api/callback-paypal', ['id' => 'E2', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['supplementary_data' => ['related_ids' => ['order_id' => 'ORD1']]]])->assertOk();

    expect($this->pedido->fresh()->estadoPago->clave)->toBe('pagado');
});
