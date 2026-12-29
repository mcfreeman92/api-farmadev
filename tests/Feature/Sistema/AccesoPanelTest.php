<?php

use App\Models\User;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;

function rolConPanel(string $nombre = 'Gerente'): Rol
{
    $rol = Rol::create(['name' => $nombre, 'guard_name' => 'web']);
    $rol->givePermissionTo(Acceso::PANEL);

    return $rol;
}

it('deja entrar al panel a un rol con acceso.panel', function () {
    $usuario = User::factory()->conRol(rolConPanel())->create();

    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($usuario);
});

it('no deja entrar al panel a un cliente del ecommerce', function () {
    $cliente = User::factory()->cliente()->create();

    $this->post(route('login.store'), ['email' => $cliente->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('no deja entrar a un usuario desactivado aunque sea Administrador', function () {
    $admin = User::factory()->administrador()->inactivo()->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('saca del panel a quien pierde el acceso con la sesión abierta', function () {
    $rol = rolConPanel();
    $usuario = User::factory()->conRol($rol)->create();

    $this->actingAs($usuario)->get(route('dashboard'))->assertOk();

    $rol->revokePermissionTo(Acceso::PANEL);

    $this->actingAs($usuario->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('muestra en el menú solo lo que el usuario puede ver', function () {
    $rol = rolConPanel();
    $rol->givePermissionTo('usuarios.ver');
    $usuario = User::factory()->conRol($rol)->create();

    $this->actingAs($usuario)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('auth.permisos', fn ($permisos) => collect($permisos)->sort()->values()->all() === ['acceso.panel', 'usuarios.ver'])
            ->missing('auth.user.password')
            ->missing('auth.user.two_factor_secret'));
});
