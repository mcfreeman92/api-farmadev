<?php

use App\Modules\Accion;
use App\Modules\Modulo;

it('arma los permisos con la forma modulo.accion', function () {
    expect(Modulo::Pedidos->permisos())->toBe([
        'pedidos.ver', 'pedidos.crear', 'pedidos.editar', 'pedidos.eliminar', 'pedidos.exportar',
    ])->and(Modulo::Auditoria->permisos())->toBe(['auditoria.ver', 'auditoria.exportar'])
        ->and(Modulo::Configuraciones->permiso(Accion::Editar))->toBe('configuraciones.editar');
});

it('enciende todos los módulos cuando la instalación no elige', function () {
    config(['farmadev.modulos' => null]);

    expect(Modulo::activos())->toHaveCount(count(Modulo::cases()));
});

it('apaga los módulos de negocio que la instalación no usa, nunca los de sistema', function () {
    config(['farmadev.modulos' => ['catalogo', 'pedidos']]);

    expect(Modulo::Catalogo->activo())->toBeTrue()
        ->and(Modulo::Lealtad->activo())->toBeFalse()
        ->and(Modulo::Roles->activo())->toBeTrue()
        ->and(Modulo::Auditoria->activo())->toBeTrue();
});
