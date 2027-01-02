<?php

use App\Models\User;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Clientes\Cliente;
use App\Modules\Pedidos\Crear\CrearPedido;
use App\Modules\Pedidos\Crear\ErrorDePedido;
use App\Modules\Pedidos\Crear\SolicitudPedido;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->sucursal = Sucursal::factory()->create();
    $this->consultor = User::factory()->conRol('Consultor')->enSucursal($this->sucursal)->create();
    $this->admin = User::factory()->administrador()->enSucursal($this->sucursal)->create();
    $this->producto = productoEn($this->sucursal, precio: 116);
});

it('entra a la tienda y ve productos con precio, pero no entra al panel', function () {
    $this->postJson('/api/ingresar', ['email' => $this->consultor->email, 'password' => 'password'])
        ->assertOk()->assertJsonPath('user.role', 'Consultor')->assertJsonPath('user.puede_comprar', false);

    Sanctum::actingAs($this->consultor);
    $this->getJson('/api/product/'.$this->producto->id)->assertOk();
    $this->getJson('/api/v2/productos')->assertOk()->assertJsonCount(1, 'datos');
    $this->getJson('/api/v2/yo')->assertOk()->assertJsonPath('puede_comprar', false);
    $this->getJson('/api/cart-user')->assertOk();

    expect($this->consultor->puedeEntrarAlPanel())->toBeFalse();
});

it('no puede armar, crear ni pagar pedidos en ninguna ruta', function (string $metodo, string $ruta) {
    // Aunque la cuenta también sea de un cliente aprobado, manda ser consultor.
    $this->consultor->assignRole('Cliente');
    Cliente::factory()->for($this->consultor)->create();
    Sanctum::actingAs($this->consultor->fresh());

    $respuesta = $this->json($metodo, $ruta, ['products' => [['id' => $this->producto->id, 'cant' => 1]], 'product_id' => $this->producto->id, 'cant' => 1, 'reward_id' => 1])->assertForbidden();

    expect($respuesta->json('code') ?? $respuesta->json('codigo'))->toBe('solo-consulta')
        ->and(Pedido::count())->toBe(0)
        ->and(CarritoItem::count())->toBe(0);
})->with([
    ['POST', '/api/compra'],
    ['POST', '/api/compra/payment/openpay'],
    ['POST', '/api/compra/payment/transfer'],
    ['GET', '/api/compra/payment/verify-3ds/abc'],
    ['POST', '/api/cart-user'],
    ['PUT', '/api/cart-user/1'],
    ['POST', '/api/lealtad/canjes'],
    ['PUT', '/api/v2/carrito/renglones'],
    ['POST', '/api/v2/checkout/cotizacion'],
    ['POST', '/api/v2/checkout/pedidos'],
    ['POST', '/api/v2/pedidos/X/pagos'],
    ['POST', '/api/v2/pedidos/X/pagos/1/confirmar'],
]);

it('tiene cubiertas todas las rutas de compra, pago y canje', function () {
    // Si se agrega una ruta que escribe en carrito, compra, pagos o canjes sin el filtro, esta prueba falla.
    $sinFiltro = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => array_intersect($r->methods(), ['POST', 'PUT', 'PATCH']) !== [] && str_starts_with($r->uri(), 'api/') && ! str_starts_with($r->uri(), 'api/integracion'))
        ->filter(fn ($r) => preg_match('#cart|carrito|compra|checkout|pagos|canjes$|payment#', $r->uri()) === 1)
        ->reject(fn ($r) => in_array('puede.comprar', $r->gatherMiddleware(), true))
        ->map(fn ($r) => $r->uri())->values()->all();

    expect($sinFiltro)->toBe(['api/compra/{id}']); // PUT: siempre responde 403
});

it('no puede operar como cliente ni que operen como él, y no hay forma de crearle un pedido', function () {
    $rol = Rol::query()->create(['name' => 'Ventas', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $rol->givePermissionTo('acceso.operar_como_cliente', 'acceso.panel');
    $this->consultor->assignRole($rol);
    $cliente = clienteAprobado($this->sucursal);
    Sanctum::actingAs($this->consultor->fresh());

    $this->withHeader('X-Operar-Como', (string) $cliente->id)->postJson('/api/compra', [])->assertForbidden();
    expect($this->consultor->fresh()->puedeEntrarAlPanel())->toBeFalse()
        ->and($this->admin->puedeOperarComo($this->consultor))->toBeFalse();

    $pedir = fn (User $cliente, ?User $quien = null) => app(CrearPedido::class)(new SolicitudPedido(cliente: $cliente, cantidades: [$this->producto->id => 1], capturadoPor: $quien));
    expect(fn () => $pedir($this->consultor->fresh()))->toThrow(ErrorDePedido::class)
        ->and(fn () => $pedir($cliente, $this->consultor->fresh()))->toThrow(ErrorDePedido::class)
        ->and(Pedido::count())->toBe(0);
});

it('se gestiona en su módulo y no en usuarios', function () {
    $this->actingAs($this->admin);
    $datos = ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'Secreta-2026-x', 'password_confirmation' => 'Secreta-2026-x', 'sucursal_id' => $this->sucursal->id];
    $this->post(route('consultores.store'), $datos)->assertSessionHasNoErrors()->assertRedirect(route('consultores.index'));
    $ana = User::query()->where('email', 'ana@example.com')->sole();
    expect($ana->getRoleNames()->all())->toBe(['Consultor']);

    $ana->createToken('x');
    $this->put(route('consultores.update', $ana), [...$datos, 'name' => 'Ana María', 'password' => '', 'password_confirmation' => ''])->assertSessionHasNoErrors();
    expect($ana->fresh()->name)->toBe('Ana María')->and($ana->tokens()->count())->toBe(1);
    $this->patch(route('consultores.estado', $ana))->assertRedirect();
    expect($ana->fresh()->activo)->toBeFalse()->and($ana->tokens()->count())->toBe(0);

    $this->get(route('consultores.index', ['q' => 'maría']))->assertInertia(fn ($p) => $p->has('consultores.data', 1));
    $this->get(route('sistema.usuarios.index'))->assertInertia(fn ($p) => $p->has('usuarios.data', 1));
    $this->post(route('sistema.usuarios.store'), [...$datos, 'email' => 'b@example.com', 'roles' => ['Consultor']])->assertSessionHasErrors('roles.0');
    $this->get(route('consultores.edit', clienteAprobado($this->sucursal)))->assertNotFound();
});

it('protege el rol y respeta permisos y sucursal', function () {
    $this->actingAs($this->admin);
    $rol = Rol::findByName('Consultor');
    $this->get(route('sistema.roles.edit', $rol))->assertForbidden();
    $this->delete(route('sistema.roles.destroy', $rol))->assertForbidden();

    $gestor = Rol::query()->create(['name' => 'Gestor', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $gestor->givePermissionTo('acceso.panel', 'consultores.ver', 'consultores.editar');
    $deOtra = User::factory()->conRol($gestor)->enSucursal(Sucursal::factory()->create())->create();
    $propio = User::factory()->conRol($gestor)->enSucursal($this->sucursal)->create();

    $this->actingAs($deOtra)->get(route('consultores.edit', $this->consultor))->assertNotFound();
    $this->actingAs($propio)->get(route('consultores.edit', $this->consultor))->assertOk();
    $this->get(route('consultores.create'))->assertForbidden();

    // Un Administrador con el rol de más no se puede cambiar desde aquí.
    $this->admin->assignRole('Consultor');
    $this->actingAs($propio)->get(route('consultores.edit', $this->admin))->assertForbidden();
});

it('al actualizar conserva un rol propio que se llamaba igual', function () {
    DB::table('roles')->where('name', 'Consultor')->update(['alcance' => 'global']);
    Rol::findByName('Consultor')->givePermissionTo('reportes.ver');
    (require database_path('migrations/2026_12_31_000300_rol_consultor_fijo.php'))->up();

    expect(Rol::findByName('Consultor (anterior)')->hasPermissionTo('reportes.ver'))->toBeTrue()
        ->and($this->consultor->fresh()->getRoleNames()->all())->toBe(['Consultor (anterior)'])
        ->and(Rol::findByName('Consultor')->permissions->pluck('name')->all())->toBe(['acceso.ecommerce']);
});
