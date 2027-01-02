<?php

use App\Models\User;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\EstadoCanje;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\Notificaciones\CanjeActualizado;
use App\Modules\Lealtad\Notificaciones\CanjeRecibido;
use App\Modules\Lealtad\Notificaciones\NuevoCanje;
use App\Modules\Lealtad\PedidoRevisado;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\PremioExistencia;
use App\Modules\Lealtad\Regla;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = clienteAprobado($this->sucursal);
    $this->general = Bolsa::query()->where('tipo', 'general')->sole();
    $this->regla = Regla::create([
        'bolsa_id' => $this->general->id, 'nombre' => 'Base', 'pesos_por_punto' => 10,
        'inicia_el' => now()->subYear(), 'termina_el' => now()->addMonth(),
    ]);
    $this->admin = User::factory()->administrador()->enSucursal($this->sucursal)->create();
    $rol = Rol::query()->firstOrCreate(['name' => 'Gerente lealtad', 'guard_name' => 'web'], ['alcance' => 'sucursal']);
    $rol->syncPermissions(['acceso.panel', 'lealtad.ver', 'lealtad.crear', 'lealtad.editar', 'lealtad.eliminar']);
    $this->gerente = User::factory()->conRol($rol)->enSucursal($this->sucursal)->create();
    $this->premio = Premio::create(['bolsa_id' => $this->general->id, 'nombre' => 'Termo', 'puntos' => 40]);
    PremioExistencia::create(['premio_id' => $this->premio->id, 'sucursal_id' => $this->sucursal->id, 'existencia' => 5]);
});

function pedidoSinPuntos($test, string $estado): Pedido
{
    config(['farmadev.modulos' => ['catalogo', 'pedidos', 'carrito', 'precios', 'pagos']]);
    Sanctum::actingAs($test->cliente);
    $id = $test->postJson('/api/compra', ['products' => [['id' => productoEn($test->sucursal, precio: 100)->id, 'cant' => 1]]])->assertOk()->json('id_compra');
    config(['farmadev.modulos' => null]);

    return tap(Pedido::findOrFail($id))->forceFill(['estado_pago_id' => EstadoPago::query()->where('clave', $estado)->value('id')])->save()
        ? Pedido::findOrFail($id) : throw new RuntimeException;
}

it('nombra los tipos de bolsa como Luin', function () {
    Bolsa::create(['tipo' => 'laboratorio', 'laboratorio_id' => Laboratorio::factory()->create()->id, 'nombre' => 'Lab']);
    Sanctum::actingAs($this->cliente);

    $this->getJson('/api/lealtad/bolsas')->assertOk()->assertJsonPath('data.0.type', 'general')->assertJsonPath('data.1.type', 'lab');
});

it('dice que el pedido ya se procesó aunque no dé puntos', function () {
    $this->regla->update(['monto_minimo' => 5000]);
    Sanctum::actingAs($this->cliente);
    $id = $this->postJson('/api/compra', ['products' => [['id' => productoEn($this->sucursal)->id, 'cant' => 1]]])->json('id_compra');

    $this->getJson("/api/lealtad/pedido/{$id}")->assertOk()->assertJsonPath('data', [])->assertJsonPath('processed', true);
});

it('avisa el canje al equipo de la sucursal y al cliente, y cada cambio al cliente', function () {
    Notification::fake();
    $ajeno = User::factory()->conRol($this->gerente->roles->first())->enSucursal(Sucursal::factory()->create())->create();
    app(Monedero::class)->ajustar($this->cliente, $this->general, 100, 'Regalo');
    $canje = app(Monedero::class)->canjear($this->cliente, $this->premio);

    Notification::assertSentTo([$this->admin, $this->gerente], NuevoCanje::class);
    Notification::assertNotSentTo($ajeno, NuevoCanje::class);
    Notification::assertSentTo($this->cliente, CanjeRecibido::class, fn ($n) => str_contains(implode(' ', $n->toMail($this->cliente)->introLines), 'saldo disponible en esa bolsa es de 60 pts'));

    app(Monedero::class)->cambiarEstado($canje, EstadoCanje::Rechazado, $this->admin, 'Sin piezas');
    Notification::assertSentTo($this->cliente, CanjeActualizado::class, fn ($n, $canales) => $canales === ['database', 'mail']
        && str_contains(implode(' ', $n->toMail($this->cliente)->introLines), 'Motivo: Sin piezas'));
});

it('no manda correo al cliente que cancela su propio canje', function () {
    app(Monedero::class)->ajustar($this->cliente, $this->general, 100, 'Regalo');
    $canje = app(Monedero::class)->canjear($this->cliente, $this->premio);
    Notification::fake();
    Sanctum::actingAs($this->cliente);
    $this->postJson("/api/lealtad/canjes/{$canje->id}/cancelar")->assertOk();

    Notification::assertSentTo($this->cliente, CanjeActualizado::class, fn ($n, $canales) => $canales === ['database']);
});

it('deja que la sucursal solo prepare y entregue sus canjes', function () {
    app(Monedero::class)->ajustar($this->cliente, $this->general, 100, 'Regalo');
    $canje = app(Monedero::class)->canjear($this->cliente, $this->premio);

    $this->actingAs($this->gerente)->patch(route('lealtad.canjes.estado', $canje), ['estado' => 'aprobado'])->assertForbidden();
    $this->actingAs($this->gerente)->get(route('lealtad.canjes.ver', $canje))
        ->assertInertia(fn ($p) => $p->component('lealtad/canje')->where('canje.siguientes', [])->has('canje.historial', 1));
    $this->actingAs($this->admin)->patch(route('lealtad.canjes.estado', $canje), ['estado' => 'aprobado'])->assertRedirect();
    $this->actingAs($this->gerente)->patch(route('lealtad.canjes.estado', $canje), ['estado' => 'cancelado'])->assertForbidden();
    $this->actingAs($this->gerente)->patch(route('lealtad.canjes.estado', $canje), ['estado' => 'en_preparacion'])->assertRedirect();
    $this->actingAs($this->gerente)->patch(route('lealtad.canjes.estado', $canje), ['estado' => 'entregado'])->assertRedirect();

    expect($canje->fresh()->estado)->toBe(EstadoCanje::Entregado);

    $ajeno = User::factory()->conRol($this->gerente->roles->first())->enSucursal(Sucursal::factory()->create())->create();
    $this->actingAs($ajeno)->get(route('lealtad.canjes.ver', $canje))->assertNotFound();
});

it('reserva el programa de puntos a quien ve todas las sucursales', function () {
    $this->actingAs($this->gerente);
    $this->get(route('lealtad.resumen'))->assertForbidden();
    $this->get(route('recursos.index', 'reglas-lealtad'))->assertOk()->assertInertia(fn ($p) => $p->where('puede.editar', false));
    $this->post(route('recursos.store', 'campanas-lealtad'), [])->assertForbidden();
    $this->post(route('lealtad.ajuste', $this->cliente), ['bolsa_id' => $this->general->id, 'puntos' => 5, 'motivo' => 'x'])->assertForbidden();
    $this->put(route('lealtad.existencias.guardar', $this->premio), ['filas' => [['sucursal_id' => $this->sucursal->id, 'existencia' => 9]]])->assertForbidden();
});

it('guarda reglas con campaña y productos, y limpia lo que el alcance no usa', function () {
    $this->actingAs($this->admin);
    $this->post(route('recursos.store', 'campanas-lealtad'), ['nombre' => 'Verano', 'bolsa_id' => $this->general->id, 'inicia_el' => '2026-01-01', 'termina_el' => '2030-01-01', 'activa' => true])->assertSessionHasNoErrors();
    $campana = $this->general->campanas()->sole();
    $producto = productoEn($this->sucursal);
    $datos = [
        'nombre' => 'Solo uno', 'bolsa_id' => $this->general->id, 'campana_id' => $campana->id, 'pesos_por_punto' => 5, 'multiplicador' => 1,
        'alcance' => 'productos', 'productos' => [$producto->id], 'categorias' => [Categoria::factory()->create()->id], 'inicia_el' => '2026-01-01', 'termina_el' => '2030-01-01', 'activa' => true,
    ];
    $this->post(route('recursos.store', 'reglas-lealtad'), $datos)->assertSessionHasNoErrors();
    $regla = Regla::query()->where('nombre', 'Solo uno')->sole();

    expect($regla->productos->modelKeys())->toBe([$producto->id])
        ->and($regla->categorias)->toBeEmpty()
        ->and($regla->campana_id)->toBe($campana->id);

    $this->get(route('recursos.edit', ['reglas-lealtad', $regla->id]))->assertInertia(fn ($p) => $p->where('valores.productos.0.id', $producto->id)
        ->where('valores.inicia_el', '2026-01-01'));
    $this->post(route('recursos.update', ['reglas-lealtad', $regla->id]), [...$datos, 'productos' => [999999]])->assertSessionHasErrors('productos.0');
});

it('cuida la bolsa general, las bolsas con movimientos y los premios con canjes', function () {
    $this->actingAs($this->admin);
    $this->post(route('recursos.store', 'bolsas'), ['nombre' => 'Otra', 'activa' => true])->assertSessionHasErrors('laboratorio_id');
    $this->delete(route('recursos.destroy', ['bolsas', $this->general->id]))->assertSessionHas('inertia.flash_data.toast.type', 'warning');

    $lab = Bolsa::create(['tipo' => 'laboratorio', 'laboratorio_id' => Laboratorio::factory()->create()->id, 'nombre' => 'Lab']);
    app(Monedero::class)->ajustar($this->cliente, $lab, 5, 'x');
    $this->delete(route('recursos.destroy', ['bolsas', $lab->id]));

    app(Monedero::class)->ajustar($this->cliente, $this->general, 100, 'Regalo');
    app(Monedero::class)->canjear($this->cliente, $this->premio);
    $this->delete(route('recursos.destroy', ['premios', $this->premio->id]));

    expect($this->general->fresh())->not->toBeNull()
        ->and($lab->fresh()->activa)->toBeFalse()
        ->and($this->premio->fresh()->activo)->toBeFalse();
});

it('no baja las existencias de lo apartado y vacío quita la sucursal', function () {
    app(Monedero::class)->ajustar($this->cliente, $this->general, 100, 'Regalo');
    $canje = app(Monedero::class)->canjear($this->cliente, $this->premio);
    $guardar = fn ($cuantas) => $this->actingAs($this->admin)->put(route('lealtad.existencias.guardar', $this->premio), ['filas' => [['sucursal_id' => $this->sucursal->id, 'existencia' => $cuantas]]]);

    $guardar(0)->assertSessionHasErrors('filas.0.existencia');
    $guardar(null)->assertSessionHasErrors('filas.0.existencia');
    app(Monedero::class)->cambiarEstado($canje, EstadoCanje::Cancelado, $this->admin);
    $guardar(null)->assertSessionHasNoErrors();

    Sanctum::actingAs($this->cliente);
    $this->getJson('/api/lealtad/premios')->assertOk()->assertJsonPath('data', []);
});

it('registra pedidos anteriores y deja por revisar los pagados sin cobro', function () {
    $pagado = pedidoSinPuntos($this, 'pagado');
    $pendiente = pedidoSinPuntos($this, 'pendiente');
    $cancelado = pedidoSinPuntos($this, 'cancelado');
    expect(Movimiento::count())->toBe(0);

    $desde = now()->toDateString();
    $this->artisan('lealtad:historico')->assertFailed();
    $this->artisan("lealtad:historico --desde={$desde} --simular")->assertSuccessful();
    expect(PedidoRevisado::count())->toBe(0);
    $this->artisan("lealtad:historico --desde={$desde}")->assertSuccessful();
    $this->artisan("lealtad:historico --desde={$desde}")->assertSuccessful();

    $estado = fn (Pedido $p) => Movimiento::query()->where('pedido_id', $p->id)->sole()->estado->value;
    expect($estado($pagado))->toBe('pendiente')->and($estado($pendiente))->toBe('pendiente')->and($estado($cancelado))->toBe('cancelado');

    $this->actingAs($this->admin)->get(route('lealtad.resumen'))
        ->assertInertia(fn ($p) => $p->has('porRevisar', 1)->where('porRevisar.0.id', $pagado->id)->where('porRevisar.0.puntos', 10)->where('bolsas.0.pendientes', 20));
    $this->post(route('lealtad.pedidos.decidir', $pagado), ['decision' => 'aprobar'])->assertRedirect();
    expect($estado($pagado))->toBe('acreditado');
    $this->post(route('lealtad.pedidos.decidir', $pagado), ['decision' => 'rechazar'])->assertNotFound();
    $this->get(route('clientes.index'))->assertInertia(fn ($p) => $p->where('clientes.data.0.puntos', 10));
});
