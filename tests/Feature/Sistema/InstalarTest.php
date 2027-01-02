<?php

use App\Models\User;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sistema\Acceso\RolFijo;
use App\Modules\Sucursales\Sucursal;

it('prepara una instalación nueva con su primer administrador', function () {
    $this->artisan('farmadev:instalar', ['--sucursal' => 'Matriz', '--nombre' => 'Dueña', '--email' => 'duena@example.com'])
        ->expectsQuestion('Contraseña del administrador', 'una-clave-larga')
        ->expectsQuestion('Repite la contraseña', 'una-clave-larga')
        ->assertSuccessful();

    $admin = User::where('email', 'duena@example.com')->sole();

    expect($admin->hasRole(RolFijo::Administrador->value))->toBeTrue()
        ->and($admin->sucursal?->nombre)->toBe('Matriz')
        ->and(Sucursal::count())->toBe(1)
        ->and(Rol::where('name', RolFijo::AsistenteDeCompra->value)->sole()->hasPermissionTo(Acceso::OPERAR_COMO_CLIENTE))->toBeTrue()
        ->and(Rol::where('name', 'Responsable de Inventario')->sole()->alcance->value)->toBe('sucursal');
});

it('no crea un segundo administrador si ya hay uno', function () {
    User::factory()->administrador()->create();

    $this->artisan('farmadev:instalar', ['--sucursal' => 'Matriz'])->assertSuccessful();

    expect(User::role(RolFijo::Administrador->value)->count())->toBe(1);
});

it('rechaza contraseñas que no coinciden', function () {
    $this->artisan('farmadev:instalar', ['--sucursal' => 'Matriz', '--nombre' => 'Dueña', '--email' => 'duena@example.com'])
        ->expectsQuestion('Contraseña del administrador', 'una-clave-larga')
        ->expectsQuestion('Repite la contraseña', 'otra-clave-larga')
        ->assertFailed();

    expect(User::where('email', 'duena@example.com')->exists())->toBeFalse();
});
