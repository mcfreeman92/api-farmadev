<?php

use App\Models\User;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sistema\Acceso\RolFijo;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = User::factory()->administrador()->create();
});

it('lista los roles', function () {
    $this->actingAs($this->admin)->get(route('sistema.roles.index'))
        ->assertInertia(fn ($page) => $page
            ->component('sistema/roles/index')
            ->has('roles', count(RolFijo::cases())));
});

it('crea un rol con permisos por módulo y alcance por sucursal', function () {
    $this->actingAs($this->admin)->post(route('sistema.roles.store'), [
        'name' => 'Gerente de sucursal',
        'alcance' => 'sucursal',
        'permisos' => [Acceso::PANEL, 'pedidos.ver', 'pedidos.editar'],
    ])->assertRedirect(route('sistema.roles.index'));

    $rol = Rol::findByName('Gerente de sucursal');

    expect($rol->alcance->value)->toBe('sucursal')
        ->and($rol->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['acceso.panel', 'pedidos.editar', 'pedidos.ver']);
});

it('rechaza permisos que no existen y nombres de roles fijos', function () {
    $this->actingAs($this->admin)->post(route('sistema.roles.store'), [
        'name' => 'Cliente',
        'alcance' => 'global',
        'permisos' => ['pedidos.volar'],
    ])->assertSessionHasErrors(['name', 'permisos.0']);
});

it('no ofrece permisos de módulos apagados', function () {
    config(['farmadev.modulos' => ['catalogo']]);

    $this->actingAs($this->admin)->post(route('sistema.roles.store'), [
        'name' => 'Lealtad',
        'alcance' => 'global',
        'permisos' => ['lealtad.ver'],
    ])->assertSessionHasErrors('permisos.0');
});

it('no deja editar ni borrar los roles fijos, ni siquiera al Administrador', function (string $nombre) {
    $rol = Rol::findByName($nombre);

    $this->actingAs($this->admin)->get(route('sistema.roles.edit', $rol))->assertForbidden();
    $this->actingAs($this->admin)->put(route('sistema.roles.update', $rol), [
        'name' => 'Otro', 'alcance' => 'global', 'permisos' => [],
    ])->assertForbidden();
    $this->actingAs($this->admin)->delete(route('sistema.roles.destroy', $rol))->assertForbidden();

    expect(Rol::where('name', $nombre)->exists())->toBeTrue();
})->with([RolFijo::Cliente->value, RolFijo::Administrador->value]);

it('no borra un rol que tiene usuarios', function () {
    $rol = Rol::create(['name' => 'Vendedor', 'guard_name' => 'web']);
    User::factory()->conRol($rol)->create();

    $this->actingAs($this->admin)->delete(route('sistema.roles.destroy', $rol));

    expect(Rol::where('name', 'Vendedor')->exists())->toBeTrue();
});

it('pide permiso de roles para entrar a la pantalla', function () {
    $rol = Rol::create(['name' => 'Asistente', 'guard_name' => 'web']);
    $rol->givePermissionTo(Acceso::PANEL);
    $usuario = User::factory()->conRol($rol)->create();

    $this->actingAs($usuario)->get(route('sistema.roles.index'))->assertForbidden();
    $this->actingAs($usuario)->post(route('sistema.roles.store'), [
        'name' => 'Nuevo', 'alcance' => 'global', 'permisos' => [],
    ])->assertForbidden();
});

it('deja en la auditoría quién cambió los permisos de un rol', function () {
    $rol = Rol::create(['name' => 'Vendedor', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->put(route('sistema.roles.update', $rol), [
        'name' => 'Vendedor',
        'alcance' => 'global',
        'permisos' => ['pedidos.ver'],
    ]);

    $registro = Activity::where('event', 'permisos')->sole();

    expect($registro->causer->is($this->admin))->toBeTrue()
        ->and($registro->properties['attributes']['permisos'])->toBe(['pedidos.ver']);
});
