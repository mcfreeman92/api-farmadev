<?php

use App\Models\User;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Alcance;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->sucursal = Sucursal::factory()->create();
    $rol = Rol::create(['name' => 'Vendedor', 'guard_name' => 'web', 'alcance' => Alcance::Sucursal]);
    $rol->givePermissionTo(Acceso::OPERAR_COMO_CLIENTE);
    $this->vendedor = User::factory()->conRol($rol)->enSucursal($this->sucursal)->create();
    $this->cliente = clienteAprobado($this->sucursal);
});

it('pide elegir cliente al vendedor salvo en su perfil', function () {
    Sanctum::actingAs($this->vendedor);

    $this->getJson('/api/cart-user')
        ->assertStatus(428)
        ->assertExactJson(['msg' => 'Selecciona el cliente con el que vas a operar.', 'code' => 'CLIENTE_REQUERIDO']);

    $this->getJson('/api/perfil')->assertOk()->assertJsonPath('data.id', $this->vendedor->id);
});

it('compra a nombre de un cliente de su sucursal', function () {
    Sanctum::actingAs($this->vendedor);
    $producto = productoEn($this->sucursal);

    $this->withHeader('X-Operar-Como', (string) $this->cliente->id)
        ->postJson('/api/cart-user', ['product_id' => $producto->id, 'cant' => 1])
        ->assertOk();

    expect(CarritoItem::sole()->user_id)->toBe($this->cliente->id);

    $registro = Activity::query()->where('log_name', 'operar_como_cliente')->sole();
    expect($registro->causer_id)->toBe($this->vendedor->id)
        ->and($registro->subject_id)->toBe($this->cliente->id)
        ->and($registro->properties['ruta'])->toBe('/api/cart-user');
});

it('no deja operar con clientes ajenos ni tocar su cuenta', function () {
    Sanctum::actingAs($this->vendedor);
    $deOtraSucursal = clienteAprobado();
    $deOtroVendedor = clienteAprobado($this->sucursal);
    $deOtroVendedor->cliente->update(['vendedor_id' => User::factory()->create()->id]);

    foreach ([$deOtraSucursal, $deOtroVendedor] as $ajeno) {
        $this->withHeader('X-Operar-Como', (string) $ajeno->id)->getJson('/api/cart-user')
            ->assertStatus(403)
            ->assertExactJson(['msg' => 'Ese cliente no está asignado a tu cuenta.']);
    }

    $this->withHeader('X-Operar-Como', (string) $this->cliente->id)
        ->postJson('/api/editarperfil', ['name' => 'X'])
        ->assertStatus(403)
        ->assertExactJson(['msg' => 'Esta acción no está disponible mientras operas como un cliente.']);
});

it('no deja a un cliente operar como otro', function () {
    Sanctum::actingAs(clienteAprobado($this->sucursal));

    $this->withHeader('X-Operar-Como', (string) $this->cliente->id)->getJson('/api/cart-user')
        ->assertStatus(403)
        ->assertExactJson(['msg' => 'No autorizado para operar como otro usuario.']);
});

it('lista los clientes que puede atender el vendedor', function () {
    clienteAprobado();
    $pendiente = clienteAprobado($this->sucursal);
    $pendiente->cliente->update(['estado' => 'pendiente']);
    Sanctum::actingAs($this->vendedor);

    $this->getJson('/api/vendedor/clientes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->cliente->id)
        ->assertJsonStructure(['data' => [['id', 'name', 'apellidos', 'nombre_farmacia', 'email', 'num_ciente', 'celular', 'telefono']]]);
});

it('cierra la sesión del vendedor aunque opere como cliente', function () {
    $this->vendedor->createToken('app');
    Sanctum::actingAs($this->vendedor);

    $this->withHeader('X-Operar-Como', (string) $this->cliente->id)->postJson('/api/desconectar')->assertOk();

    expect($this->vendedor->tokens()->count())->toBe(0);
});
