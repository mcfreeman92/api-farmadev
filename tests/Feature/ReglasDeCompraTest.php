<?php

use App\Models\User;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\Reglas\ReglaCompra;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Alcance;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(12, 0)); // miércoles
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = clienteAprobado($this->sucursal);
    $this->a = productoEn($this->sucursal, precio: 100);
    $this->b = productoEn($this->sucursal, precio: 100);
    Sanctum::actingAs($this->cliente);
});

function reglaDe(array $datos, array $productos = [], array $clientes = []): ReglaCompra
{
    $regla = ReglaCompra::create(['nombre' => 'Regla', ...$datos]);
    $regla->productos()->sync($productos);
    $regla->clientes()->sync($clientes);

    return $regla;
}

function pedir(array $piezas)
{
    return test()->postJson('/api/compra', ['products' => array_map(fn (int $id, int $cant) => ['id' => $id, 'cant' => $cant], array_keys($piezas), $piezas)]);
}

it('limita piezas por periodo y vuelve a permitir en el siguiente', function (string $periodo, string $mismo, string $siguiente) {
    reglaDe(['tipo' => 'max_piezas', 'valor' => 5, 'periodo' => $periodo], [$this->a->id]);

    pedir([$this->a->id => 3])->assertOk();
    $this->travelTo(now()->modify($mismo));
    pedir([$this->a->id => 3])->assertStatus(422)->assertJsonPath('code', 'regla-de-compra')
        ->assertJsonPath('disponible', 2)->assertJsonPath('productos', [$this->a->id]);
    pedir([$this->b->id => 20])->assertOk();
    pedir([$this->a->id => 2])->assertOk();

    $this->travelTo(now()->modify($siguiente));
    pedir([$this->a->id => 5])->assertOk();
})->with([
    'día' => ['dia', '+3 hours', '+1 day'],
    'semana' => ['semana', '+4 days', '+1 day'],
    'mes' => ['mes', '+15 days', '+1 day'],
]);

it('suma los productos elegidos o los cuenta por separado', function () {
    $regla = reglaDe(['tipo' => 'max_piezas', 'valor' => 5, 'periodo' => 'pedido'], [$this->a->id, $this->b->id]);
    pedir([$this->a->id => 5, $this->b->id => 5])->assertOk();

    $regla->update(['sumar_productos' => true]);
    pedir([$this->a->id => 3, $this->b->id => 3])->assertStatus(422)->assertJsonPath('disponible', 5);
    pedir([$this->a->id => 3, $this->b->id => 2])->assertOk();
});

it('limita cuántas veces se compra y no cuenta pedidos cancelados', function () {
    reglaDe(['tipo' => 'max_compras', 'valor' => 2, 'periodo' => 'mes'], [$this->a->id]);

    pedir([$this->a->id => 1])->assertOk();
    pedir([$this->a->id => 1, $this->b->id => 1])->assertOk();
    pedir([$this->a->id => 1])->assertStatus(422)->assertJsonPath('code', 'regla-de-compra');

    Pedido::query()->oldest('id')->first()->update(['estado_pago_id' => EstadoPago::where('clave', 'cancelado')->value('id')]);
    pedir([$this->a->id => 1])->assertOk();
});

it('pide el mínimo en pesos o en piezas, con el mensaje del administrador', function () {
    reglaDe(['tipo' => 'min_monto', 'valor' => 500, 'mensaje' => 'Junta $500 para el envío.']);
    reglaDe(['tipo' => 'min_piezas', 'valor' => 3], [$this->a->id]);

    pedir([$this->b->id => 1])->assertStatus(422)->assertJsonPath('code', 'compra-minima')->assertJsonPath('msg', 'Junta $500 para el envío.');
    pedir([$this->a->id => 2, $this->b->id => 9])->assertStatus(422)->assertJsonPath('code', 'regla-de-compra');
    pedir([$this->b->id => 9])->assertOk();
    pedir([$this->a->id => 3, $this->b->id => 9])->assertOk();
});

it('aplica solo a los clientes, sucursal y fechas de la regla', function () {
    $otro = clienteAprobado($this->sucursal);
    $base = ['tipo' => 'max_piezas', 'valor' => 1, 'periodo' => 'pedido'];
    reglaDe($base, [], [$otro->id]);
    reglaDe([...$base, 'sucursal_id' => Sucursal::factory()->create()->id]);
    reglaDe([...$base, 'activa' => false]);
    reglaDe([...$base, 'termina_el' => '2026-12-15']);
    reglaDe([...$base, 'inicia_el' => '2026-12-17']);
    pedir([$this->a->id => 4])->assertOk();

    Sanctum::actingAs($otro);
    pedir([$this->a->id => 4])->assertStatus(422);
});

it('ajusta el carrito de las dos APIs a la regla más estricta', function () {
    config(['farmadev.pasarelas' => ['transferencia']]);
    $this->a->update(['venta_maxima_diaria' => 8]);
    reglaDe(['tipo' => 'max_piezas', 'valor' => 6, 'periodo' => 'dia', 'sumar_productos' => true], [$this->a->id, $this->b->id]);
    pedir([$this->b->id => 1])->assertOk();
    CarritoItem::create(['user_id' => $this->cliente->id, 'producto_id' => $this->b->id, 'cantidad' => 2]);

    $this->putJson('/api/v2/carrito/renglones', ['producto_id' => $this->a->id, 'cantidad' => 9])->assertOk()
        ->assertJsonPath('avisos.0.detalles.disponible', 3);
    $this->postJson('/api/cart-user', ['product_id' => $this->a->id, 'cant' => 1])->assertStatus(400)->assertJsonPath('code', 'limit-exceeded');

    $this->postJson('/api/v2/checkout/cotizacion', ['tipo_entrega' => 'recogida', 'tipo_comprobante' => 'ticket', 'forma_pago' => 'transferencia'])->assertOk()->assertJsonPath('se_puede_comprar', true);
    CarritoItem::query()->where('producto_id', $this->a->id)->update(['cantidad' => 4]);
    $this->postJson('/api/v2/checkout/cotizacion', ['tipo_entrega' => 'recogida', 'tipo_comprobante' => 'ticket', 'forma_pago' => 'transferencia'])->assertOk()
        ->assertJsonPath('se_puede_comprar', false)->assertJsonPath('renglones.0.problema.codigo', 'regla-de-compra');
});

it('se administra desde el panel con sus validaciones', function () {
    $this->actingAs(User::factory()->administrador()->create());
    $datos = [
        'nombre' => 'Tope mensual', 'tipo' => 'max_piezas', 'valor' => 5, 'periodo' => 'mes', 'sumar_productos' => false,
        'sucursal_id' => null, 'activa' => true, 'productos' => [$this->a->id], 'clientes' => [$this->cliente->id],
    ];

    $this->post(route('reglas-compra.store'), $datos)->assertSessionHasNoErrors()->assertRedirect(route('reglas-compra.index'));
    $regla = ReglaCompra::sole();
    expect($regla->productos->modelKeys())->toBe([$this->a->id])->and($regla->clientes->modelKeys())->toBe([$this->cliente->id]);

    $this->get(route('reglas-compra.index'))->assertInertia(fn ($p) => $p->where('reglas.data.0.resumen', 'Hasta 5 piezas al mes de cada producto'));
    $this->get(route('reglas-compra.edit', $regla))->assertInertia(fn ($p) => $p->where('regla.clientes.0.id', $this->cliente->id));
    $this->getJson(route('reglas-compra.clientes', ['q' => $this->cliente->email]))->assertOk()->assertJsonPath('0.id', $this->cliente->id);

    $this->post(route('reglas-compra.store'), [...$datos, 'tipo' => 'min_monto'])->assertSessionHasErrors('periodo');
    $this->post(route('reglas-compra.store'), [...$datos, 'valor' => 1.5])->assertSessionHasErrors('valor');
    $this->post(route('reglas-compra.store'), [...$datos, 'clientes' => [999999]])->assertStatus(422);
    expect(ReglaCompra::count())->toBe(1);

    $this->delete(route('reglas-compra.destroy', $regla))->assertRedirect();
    expect(ReglaCompra::count())->toBe(0);
});

it('quien ve una sucursal no cambia reglas generales ni de otra', function () {
    $rol = Rol::create(['name' => 'Gerente de reglas', 'guard_name' => 'web', 'alcance' => Alcance::Sucursal]);
    $rol->givePermissionTo([Acceso::PANEL, 'precios.ver', 'precios.crear', 'precios.editar', 'precios.eliminar']);
    $this->actingAs(User::factory()->conRol($rol)->enSucursal($this->sucursal)->create());
    $general = reglaDe(['tipo' => 'min_monto', 'valor' => 100]);
    $ajena = reglaDe(['tipo' => 'min_monto', 'valor' => 100, 'sucursal_id' => Sucursal::factory()->create()->id]);

    $this->get(route('reglas-compra.edit', $general))->assertOk()->assertInertia(fn ($p) => $p->where('editable', false));
    $this->get(route('reglas-compra.edit', $ajena))->assertNotFound();
    $this->delete(route('reglas-compra.destroy', $general))->assertForbidden();
    $this->post(route('reglas-compra.store'), [
        'nombre' => 'X', 'tipo' => 'min_monto', 'valor' => 5, 'periodo' => 'pedido', 'sumar_productos' => false, 'activa' => true, 'productos' => [], 'clientes' => [],
    ])->assertSessionHasErrors('sucursal_id');
});
