<?php

use App\Models\User;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;

beforeEach(function () {
    $this->matriz = Sucursal::factory()->create(['nombre' => 'Matriz']);
    $this->norte = Sucursal::factory()->create(['nombre' => 'Norte']);
    $this->admin = User::factory()->administrador()->enSucursal($this->matriz)->create();

    $this->gerente = Rol::create(['name' => 'Gerente', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $this->gerente->givePermissionTo([Acceso::PANEL, 'usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.eliminar', 'pedidos.ver']);

    $this->vendedor = Rol::create(['name' => 'Vendedor', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $this->vendedor->givePermissionTo([Acceso::PANEL, 'pedidos.ver']);
});

function datosUsuario(array $cambios = []): array
{
    return [
        'name' => 'Ana López',
        'email' => 'ana@example.com',
        'password' => 'una-clave-larga',
        'password_confirmation' => 'una-clave-larga',
        'roles' => ['Vendedor'],
        ...$cambios,
    ];
}

it('crea un usuario interno con sucursal y roles', function () {
    $this->actingAs($this->admin)
        ->post(route('sistema.usuarios.store'), datosUsuario(['sucursal_id' => $this->norte->id]))
        ->assertRedirect(route('sistema.usuarios.index'));

    $ana = User::where('email', 'ana@example.com')->sole();

    expect($ana->sucursal_id)->toBe($this->norte->id)
        ->and($ana->hasRole('Vendedor'))->toBeTrue()
        ->and($ana->password)->not->toBe('una-clave-larga');
});

it('lista solo los usuarios de su sucursal a quien tiene alcance por sucursal', function () {
    $gerente = User::factory()->conRol($this->gerente)->enSucursal($this->norte)->create();
    User::factory()->conRol($this->vendedor)->enSucursal($this->norte)->create();
    User::factory()->conRol($this->vendedor)->enSucursal($this->matriz)->create();
    User::factory()->cliente()->enSucursal($this->norte)->create();

    $this->actingAs($gerente)->get(route('sistema.usuarios.index'))
        ->assertInertia(fn ($page) => $page
            ->component('sistema/usuarios/index')
            ->has('usuarios.data', 2));
});

it('no deja a un gerente tocar usuarios de otra sucursal', function () {
    $gerente = User::factory()->conRol($this->gerente)->enSucursal($this->norte)->create();
    $ajeno = User::factory()->conRol($this->vendedor)->enSucursal($this->matriz)->create();

    $this->actingAs($gerente)->get(route('sistema.usuarios.edit', $ajeno))->assertForbidden();
    $this->actingAs($gerente)->patch(route('sistema.usuarios.estado', $ajeno))->assertForbidden();

    $this->actingAs($gerente)
        ->post(route('sistema.usuarios.store'), datosUsuario(['sucursal_id' => $this->matriz->id]))
        ->assertSessionHasErrors('sucursal_id');
});

it('no deja a nadie dar un rol con más permisos que los suyos', function () {
    $gerente = User::factory()->conRol($this->gerente)->enSucursal($this->norte)->create();
    $poderoso = Rol::create(['name' => 'Poderoso', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $poderoso->givePermissionTo(['roles.editar']);

    $this->actingAs($gerente)
        ->post(route('sistema.usuarios.store'), datosUsuario([
            'sucursal_id' => $this->norte->id,
            'roles' => ['Poderoso'],
        ]))
        ->assertSessionHasErrors('roles.0');

    $this->actingAs($gerente)
        ->post(route('sistema.usuarios.store'), datosUsuario([
            'sucursal_id' => $this->norte->id,
            'roles' => ['Administrador'],
        ]))
        ->assertSessionHasErrors('roles.0');
});

it('desactiva a un usuario y le corta sus tokens de API', function () {
    $vendedor = User::factory()->conRol($this->vendedor)->enSucursal($this->norte)->create();
    $vendedor->createToken('front');

    $this->actingAs($this->admin)->patch(route('sistema.usuarios.estado', $vendedor));

    expect($vendedor->fresh()->activo)->toBeFalse()
        ->and($vendedor->tokens()->count())->toBe(0);
});

it('no deja que alguien se desactive a sí mismo', function () {
    $this->actingAs($this->admin)
        ->patch(route('sistema.usuarios.estado', $this->admin))
        ->assertForbidden();
});

it('conserva los roles que quien edita no puede dar', function () {
    $gerente = User::factory()->conRol($this->gerente)->enSucursal($this->norte)->create();
    $global = Rol::create(['name' => 'Consultor', 'guard_name' => 'web', 'alcance' => 'global']);
    $global->givePermissionTo('pedidos.ver');
    $vendedor = User::factory()->conRol($this->vendedor)->conRol($global)->enSucursal($this->norte)->create();

    $this->actingAs($gerente)->put(route('sistema.usuarios.update', $vendedor), [
        'name' => $vendedor->name,
        'email' => $vendedor->email,
        'sucursal_id' => $this->norte->id,
        'roles' => ['Vendedor'],
    ])->assertSessionHasNoErrors();

    expect($vendedor->fresh()->getRoleNames()->sort()->values()->all())->toBe(['Consultor', 'Vendedor']);
});
