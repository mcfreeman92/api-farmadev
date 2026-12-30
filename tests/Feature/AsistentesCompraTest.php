<?php

use App\Models\User;
use App\Modules\Clientes\VendedorMeta;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Destinatarios;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->sucursal = Sucursal::factory()->create();
    $this->asistente = User::factory()->conRol('Asistente de compra')->enSucursal($this->sucursal)->create();
    $this->admin = User::factory()->administrador()->enSucursal($this->sucursal)->create();
    $this->suyo = clienteAprobado($this->sucursal);
    $this->suyo->cliente->update(['vendedor_id' => $this->asistente->id]);
    $this->libre = clienteAprobado($this->sucursal);
    $this->ajeno = clienteAprobado($this->sucursal);
    $this->ajeno->cliente->update(['vendedor_id' => User::factory()->create()->id]);
});

it('en la tienda solo opera con los clientes que tiene asignados', function () {
    $this->postJson('/api/ingresar', ['email' => $this->asistente->email, 'password' => 'password'])
        ->assertOk()->assertJsonPath('user.role', 'Vendedor');

    Sanctum::actingAs($this->asistente);
    $this->getJson('/api/cart-user')->assertStatus(428);
    $this->getJson('/api/vendedor/clientes')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->suyo->id);
    $this->getJson('/api/v2/clientes-asignados')->assertOk()->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.id', $this->suyo->id);

    $this->withHeader('X-Operar-Como', (string) $this->suyo->id)->getJson('/api/cart-user')->assertOk();
    foreach ([$this->libre, $this->ajeno] as $otro) {
        $this->withHeader('X-Operar-Como', (string) $otro->id)->getJson('/api/cart-user')->assertStatus(403);
    }

    // Los puntos del cliente los canjea el cliente.
    $this->withHeader('X-Operar-Como', (string) $this->suyo->id)->postJson('/api/lealtad/canjes', [])->assertStatus(403);
});

it('no da la lista de clientes a quien no atiende clientes', function () {
    Sanctum::actingAs($this->suyo);
    $this->getJson('/api/v2/clientes-asignados')->assertStatus(403);
});

it('en el panel solo ve a sus clientes y sus pedidos, sin editar', function () {
    $suyo = Pedido::factory()->create(['user_id' => $this->suyo->id, 'sucursal_id' => $this->sucursal->id]);
    $otro = Pedido::factory()->create(['user_id' => $this->libre->id, 'sucursal_id' => $this->sucursal->id]);
    $this->actingAs($this->asistente);

    $this->get(route('clientes.index'))->assertInertia(fn ($p) => $p->has('clientes.data', 1)->where('clientes.data.0.id', $this->suyo->id));
    $this->get(route('clientes.show', $this->suyo))->assertOk();
    $this->get(route('clientes.show', $this->libre))->assertNotFound();
    $this->get(route('pedidos.index'))->assertInertia(fn ($p) => $p->has('pedidos.data', 1)->where('pedidos.data.0.id', $suyo->id));
    $this->get(route('pedidos.show', $suyo))->assertOk();
    $this->get(route('pedidos.show', $otro))->assertNotFound();
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('sistema.usuarios.index'))->assertForbidden();
    $this->get(route('asistentes-compra.create'))->assertForbidden();
    $this->post(route('asistentes-compra.asignar', $this->asistente), ['clientes' => [$this->libre->id]])->assertForbidden();

    $companero = User::factory()->conRol('Asistente de compra')->enSucursal($this->sucursal)->create();
    $this->get(route('asistentes-compra.index'))->assertInertia(fn ($p) => $p->has('asistentes', 1)->where('asistentes.0.id', $this->asistente->id));
    $this->get(route('asistentes-compra.show', $companero))->assertNotFound();
});

it('recibe solo los avisos de pedidos de sus clientes', function () {
    $avisados = fn (User $cliente) => Destinatarios::conPermiso('pedidos.ver', $this->sucursal->id, $cliente)->pluck('id');

    expect($avisados($this->suyo))->toContain($this->asistente->id)
        ->and($avisados($this->libre))->not->toContain($this->asistente->id)->toContain($this->admin->id);
});

it('se da de alta, se edita y se desactiva en su módulo', function () {
    $datos = ['name' => 'Aída', 'email' => 'aida@example.com', 'password' => 'Clave-larga-9', 'password_confirmation' => 'Clave-larga-9', 'sucursal_id' => $this->sucursal->id];

    $this->actingAs($this->admin)->post(route('asistentes-compra.store'), $datos)->assertSessionHasNoErrors()->assertRedirect();
    $aida = User::where('email', 'aida@example.com')->sole();
    expect($aida->getRoleNames()->all())->toBe(['Asistente de compra']);

    $this->put(route('asistentes-compra.update', $aida), ['name' => 'Aída Ruiz', 'email' => $aida->email, 'sucursal_id' => $this->sucursal->id])->assertSessionHasNoErrors();
    expect($aida->fresh()->name)->toBe('Aída Ruiz');

    $aida->createToken('app');
    $this->patch(route('asistentes-compra.estado', $aida));
    expect($aida->fresh()->activo)->toBeFalse()->and($aida->tokens()->count())->toBe(0);
    $this->get(route('asistentes-compra.index'))->assertInertia(fn ($p) => $p->has('asistentes', 2));

    // Un cliente no se edita desde aquí.
    $this->get(route('asistentes-compra.edit', $this->suyo))->assertNotFound();
});

it('asigna y quita clientes de su sucursal', function () {
    $deOtraSucursal = clienteAprobado();
    $this->actingAs($this->admin);

    $this->getJson(route('asistentes-compra.clientes', $this->asistente).'?q='.urlencode($this->ajeno->email))
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $this->ajeno->id);
    $this->post(route('asistentes-compra.asignar', $this->asistente), ['clientes' => [$this->libre->id, $this->ajeno->id]])->assertSessionHasNoErrors();
    expect($this->libre->cliente->fresh()->vendedor_id)->toBe($this->asistente->id)
        ->and($this->ajeno->cliente->fresh()->vendedor_id)->toBe($this->asistente->id);

    $this->post(route('asistentes-compra.asignar', $this->asistente), ['clientes' => [$deOtraSucursal->id]])->assertSessionHasErrors('clientes');
    $this->delete(route('asistentes-compra.quitar', [$this->asistente, $this->libre]))->assertRedirect();
    expect($this->libre->cliente->fresh()->vendedor_id)->toBeNull();

    $gerente = User::factory()->conRol(tap(Rol::create(['name' => 'Jefe', 'guard_name' => 'web', 'alcance' => 'sucursal']))->givePermissionTo([Acceso::PANEL, 'asistentes_compra.ver', 'asistentes_compra.editar']))
        ->enSucursal($deOtraSucursal->sucursal)->create();
    $this->actingAs($gerente)->post(route('asistentes-compra.asignar', $this->asistente), ['clientes' => [$deOtraSucursal->id]])->assertNotFound();
});

it('muda a los vendedores de antes al rol fijo sin perder clientes ni metas', function (bool $conMas) {
    $rol = Rol::create(['name' => 'Vendedor', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $rol->givePermissionTo([Acceso::PANEL, Acceso::OPERAR_COMO_CLIENTE, 'clientes.ver', ...($conMas ? ['clientes.editar'] : [])]);
    $gerente = Rol::create(['name' => 'Gerente', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $gerente->givePermissionTo('clientes.editar');
    $vendedor = User::factory()->conRol($rol)->enSucursal($this->sucursal)->create();
    $this->libre->cliente->update(['vendedor_id' => $vendedor->id]);
    VendedorMeta::create(['user_id' => $vendedor->id, 'periodo' => '2026-12', 'monto' => 10]);

    (require database_path('migrations/2026_12_31_000400_rol_asistente_de_compra_fijo.php'))->up();

    expect($vendedor->fresh()->getRoleNames()->all())->toBe(['Asistente de compra'])
        ->and($vendedor->fresh()->puedeOperarComo($this->libre->fresh()))->toBeTrue()
        ->and(VendedorMeta::where('user_id', $vendedor->id)->count())->toBe(1)
        ->and(Rol::where('name', 'Vendedor')->exists())->toBeFalse()
        ->and(Rol::where('name', 'Vendedor (anterior)')->exists())->toBe($conMas)
        ->and($gerente->fresh()->hasPermissionTo('asistentes_compra.editar'))->toBeTrue()
        ->and(DB::table('model_has_roles')->where('model_id', $vendedor->id)->count())->toBe(1);
})->with(['mismos permisos' => false, 'con permisos de más' => true]);
