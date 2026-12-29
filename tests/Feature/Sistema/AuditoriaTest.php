<?php

use App\Models\User;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;

it('registra quién cambió un usuario sin guardar su contraseña', function () {
    $admin = User::factory()->administrador()->create();
    $otro = User::factory()->administrador()->create();

    $this->actingAs($admin)->put(route('sistema.usuarios.update', $otro), [
        'name' => 'Nombre nuevo',
        'email' => $otro->email,
        'password' => 'clave-nueva-larga',
        'password_confirmation' => 'clave-nueva-larga',
        'sucursal_id' => Sucursal::factory()->create()->id,
        'roles' => ['Administrador'],
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->get(route('sistema.auditoria.index'))
        ->assertInertia(fn ($page) => $page
            ->component('sistema/auditoria')
            ->where('registros.data.0.usuario', $admin->name)
            ->where('registros.data.0.cambios.despues.name', 'Nombre nuevo')
            ->missing('registros.data.0.cambios.despues.password'));
});

it('pide auditoria.ver para entrar', function () {
    $rol = Rol::create(['name' => 'Asistente', 'guard_name' => 'web']);
    $rol->givePermissionTo(Acceso::PANEL);

    $this->actingAs(User::factory()->conRol($rol)->create())
        ->get(route('sistema.auditoria.index'))
        ->assertForbidden();
});
