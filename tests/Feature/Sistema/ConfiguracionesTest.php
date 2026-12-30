<?php

use App\Models\User;
use App\Modules\Modulo;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sistema\Configuracion\Ajuste;
use App\Modules\Sistema\Configuracion\Ajustes;

function datosConfiguracion(array $cambios = []): array
{
    return [
        'marca_nombre' => 'Farmacia Central',
        'marca_correo_contacto' => 'contacto@example.com',
        'zona_horaria' => 'America/Mexico_City',
        'correo_remitente_direccion' => 'avisos@example.com',
        'correo_remitente_nombre' => 'Farmacia Central',
        'modulos' => ['catalogo', 'pedidos', 'pagos'],
        'precios_incluyen_iva' => false,
        'marca_telefono' => '5555555555',
        'marca_whatsapp' => null,
        'marca_direccion' => 'Av. Siempre Viva 1',
        'pedido_monto_minimo' => 1500,
        'api_legado_variante' => 'dimefa',
        ...$cambios,
    ];
}

it('guarda la configuración y la aplica sin tocar el .env', function () {
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->put(route('sistema.configuraciones.update'), datosConfiguracion())
        ->assertSessionHasNoErrors();

    expect(config('app.name'))->toBe('Farmacia Central')
        ->and(config('mail.from.address'))->toBe('avisos@example.com')
        ->and(config('farmadev.modulos'))->toBe(['catalogo', 'pedidos', 'pagos'])
        ->and(config('farmadev.precios.incluyen_iva'))->toBeFalse()
        ->and(config('farmadev.marca.telefono'))->toBe('5555555555')
        ->and(config('farmadev.marca.direccion'))->toBe('Av. Siempre Viva 1')
        ->and(config('farmadev.pedidos.monto_minimo'))->toEqual(1500)
        ->and(config('farmadev.api_legado.variante'))->toBe('dimefa')
        ->and(Ajuste::where('clave', 'marca_nombre')->sole()->valor)->toBe('Farmacia Central');

    // Un arranque nuevo lee lo guardado.
    config(['app.name' => 'otro']);
    app(Ajustes::class)->aplicar();
    expect(config('app.name'))->toBe('Farmacia Central');
});

it('guarda todos los módulos encendidos como "todos"', function () {
    $admin = User::factory()->administrador()->create();
    $todos = array_map(fn (Modulo $m) => $m->value, Modulo::deNegocio());

    $this->actingAs($admin)->put(route('sistema.configuraciones.update'), datosConfiguracion(['modulos' => $todos]));

    expect(config('farmadev.modulos'))->toBeNull();
});

it('valida zona horaria y correos', function () {
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->put(route('sistema.configuraciones.update'), datosConfiguracion([
        'zona_horaria' => 'Marte/Olympus',
        'correo_remitente_direccion' => 'no-es-correo',
    ]))->assertSessionHasErrors(['zona_horaria', 'correo_remitente_direccion']);
});

it('deja ver sin editar a quien solo tiene configuraciones.ver', function () {
    $rol = Rol::create(['name' => 'Lector', 'guard_name' => 'web']);
    $rol->givePermissionTo([Acceso::PANEL, 'configuraciones.ver']);
    $usuario = User::factory()->conRol($rol)->create();

    $this->actingAs($usuario)->get(route('sistema.configuraciones.edit'))
        ->assertInertia(fn ($page) => $page->component('sistema/configuraciones')->where('puedeEditar', false));

    $this->actingAs($usuario)->put(route('sistema.configuraciones.update'), datosConfiguracion())
        ->assertForbidden();
});
