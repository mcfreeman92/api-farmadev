<?php

use App\Modules\Catalogo\Laboratorio;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\EstadoMovimiento;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\PremioExistencia;
use App\Modules\Lealtad\Regla;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Pagos\EstadoTransaccion;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\RegistrarPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sucursales\Sucursal;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = clienteAprobado($this->sucursal);
    $this->general = Bolsa::query()->where('tipo', 'general')->sole();
    $this->general->update(['nombre' => 'General']);
    Regla::create([
        'bolsa_id' => $this->general->id, 'nombre' => '1 punto por cada 10 pesos', 'pesos_por_punto' => 10,
        'inicia_el' => now()->subMonth(), 'termina_el' => now()->addMonth(), 'dias_vigencia_puntos' => 90,
    ]);
    Sanctum::actingAs($this->cliente);
});

function comprar($test, $producto, int $cant = 1): Pedido
{
    $id = $test->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => $cant]]])->assertOk()->json('id_compra');

    return Pedido::findOrFail($id);
}

it('da puntos pendientes al comprar y los acredita al pagar', function () {
    $pedido = comprar($this, productoEn($this->sucursal, precio: 116), 2);

    $movimiento = Movimiento::sole();
    expect($movimiento->puntos)->toBe(23)
        ->and($movimiento->estado)->toBe(EstadoMovimiento::Pendiente);

    $this->getJson('/api/lealtad/bolsas')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'General')
        ->assertJsonPath('data.0.pending', 23)
        ->assertJsonPath('data.0.available', 0);

    app(RegistrarPago::class)($pedido, Pasarela::Transferencia, 'REF-1', EstadoTransaccion::Aprobado, 232.0);

    $movimiento->refresh();
    expect($movimiento->estado)->toBe(EstadoMovimiento::Acreditado)
        ->and($movimiento->restantes)->toBe(23)
        ->and($movimiento->vence_el->toDateString())->toBe(now()->addDays(90)->toDateString());

    $this->getJson('/api/lealtad/bolsas')->assertJsonPath('data.0.available', 23);
    $this->getJson("/api/lealtad/pedido/{$pedido->id}")->assertOk()->assertJsonPath('data.0.status', 'Acreditado')->assertJsonPath('processed', true);
});

it('cancela los puntos si el pago se rechaza', function () {
    $pedido = comprar($this, productoEn($this->sucursal, precio: 116));

    app(RegistrarPago::class)($pedido, Pasarela::OpenPay, null, EstadoTransaccion::Rechazado, 116.0);

    expect(Movimiento::sole()->estado)->toBe(EstadoMovimiento::Cancelado)
        ->and($pedido->fresh()->estadoPago->clave)->toBe('rechazado');
});

it('manda las compras de un laboratorio con regla propia a su bolsa', function () {
    $laboratorio = Laboratorio::factory()->create();
    $bolsaLab = Bolsa::create(['tipo' => 'laboratorio', 'laboratorio_id' => $laboratorio->id, 'nombre' => 'Lab']);
    Regla::create([
        'bolsa_id' => $bolsaLab->id, 'nombre' => 'Doble', 'pesos_por_punto' => 10, 'multiplicador' => 2,
        'inicia_el' => now()->subDay(), 'termina_el' => now()->addDay(),
    ]);

    comprar($this, productoEn($this->sucursal, precio: 116, producto: ['laboratorio_id' => $laboratorio->id]));

    $movimiento = Movimiento::sole();
    expect($movimiento->bolsa_id)->toBe($bolsaLab->id)->and($movimiento->puntos)->toBe(23);
});

it('canjea gastando primero los puntos que vencen antes y libera al cancelar', function () {
    $monedero = app(Monedero::class);
    $viejos = $monedero->ajustar($this->cliente, $this->general, 30, 'Bienvenida', diasVigencia: 10);
    $nuevos = $monedero->ajustar($this->cliente, $this->general, 50, 'Promoción', diasVigencia: 100);
    $premio = Premio::create(['bolsa_id' => $this->general->id, 'nombre' => 'Termo', 'puntos' => 40]);
    PremioExistencia::create(['premio_id' => $premio->id, 'sucursal_id' => $this->sucursal->id, 'existencia' => 1]);

    $this->getJson('/api/lealtad/premios')->assertOk()->assertJsonPath('data.0.can_redeem', true);

    $canje = $this->postJson('/api/lealtad/canjes', ['reward_id' => $premio->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'Solicitado')
        ->json('data');

    expect($viejos->fresh()->restantes)->toBe(0)
        ->and($nuevos->fresh()->restantes)->toBe(40);

    $this->postJson('/api/lealtad/canjes', ['reward_id' => $premio->id])
        ->assertStatus(422)->assertJsonPath('code', 'not-eligible');

    $this->postJson("/api/lealtad/canjes/{$canje['id']}/cancelar")
        ->assertOk()->assertJsonPath('data.status', 'Cancelado');

    expect($viejos->fresh()->restantes)->toBe(30)
        ->and($monedero->disponible($this->cliente->id, $this->general->id))->toBe(80);
});

it('vence los puntos con fecha pasada', function () {
    $monedero = app(Monedero::class);
    $movimiento = $monedero->ajustar($this->cliente, $this->general, 30, 'Prueba', diasVigencia: 1);

    $this->travel(3)->days();

    expect($monedero->vencer())->toBe(1)
        ->and($movimiento->fresh()->restantes)->toBe(0)
        ->and($monedero->disponible($this->cliente->id, $this->general->id))->toBe(0);
});

it('simula los puntos del carrito', function () {
    $producto = productoEn($this->sucursal, precio: 116);
    $this->postJson('/api/cart-user', ['product_id' => $producto->id, 'cant' => 3]);

    $this->getJson('/api/lealtad/simular')->assertOk()->assertJsonPath('total', 34);
});

it('desaparece si el módulo de lealtad está apagado', function () {
    config(['farmadev.modulos' => ['catalogo', 'pedidos']]);

    $this->getJson('/api/lealtad/bolsas')->assertStatus(404);
});
