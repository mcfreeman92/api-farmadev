<?php

use App\Models\User;
use App\Modules\Modulo;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sistema\Acceso\RolFijo;
use App\Modules\Sistema\Acceso\SincronizarPermisos;
use Spatie\Permission\Models\Permission;

it('crea los permisos de todos los módulos y los de acceso', function () {
    $esperados = collect(Modulo::cases())->flatMap->permisos()->merge(Acceso::todos());

    expect(Permission::pluck('name')->sort()->values()->all())
        ->toBe($esperados->sort()->values()->all());
});

it('crea los roles fijos con el nombre exacto que buscan los fronts', function () {
    expect(Rol::pluck('name')->all())->toContain('Cliente', 'Administrador');

    expect(Rol::findByName(RolFijo::Cliente->value)->permissions->pluck('name')->all())
        ->toBe([Acceso::ECOMMERCE]);
});

it('se puede correr varias veces sin duplicar nada', function () {
    $antes = Permission::count();

    app(SincronizarPermisos::class)();
    $this->artisan('farmadev:permisos')->assertSuccessful();

    expect(Permission::count())->toBe($antes)
        ->and(Rol::where('name', RolFijo::Cliente->value)->count())->toBe(1);
});

it('da al Administrador todos los permisos sin asignarlos uno por uno', function () {
    $admin = User::factory()->administrador()->create();

    expect($admin->can('pedidos.eliminar'))->toBeTrue()
        ->and($admin->can('lealtad.exportar'))->toBeTrue()
        ->and($admin->getDirectPermissions())->toBeEmpty();
});

it('no da a un rol creado en el panel nada que no tenga marcado', function () {
    $rol = Rol::create(['name' => 'Consultor', 'guard_name' => 'web']);
    $rol->givePermissionTo(['pedidos.ver']);
    $usuario = User::factory()->conRol($rol)->create();

    expect($usuario->can('pedidos.ver'))->toBeTrue()
        ->and($usuario->can('pedidos.editar'))->toBeFalse();
});
