<?php

use App\Models\User;
use App\Modules\Pedidos\Crear\CrearPedido;
use App\Modules\Pedidos\Crear\SolicitudPedido;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Alcance;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->centro = Sucursal::factory()->create(['nombre' => 'Centro']);
    $this->norte = Sucursal::factory()->create(['nombre' => 'Norte']);
    $crear = app(CrearPedido::class);
    $crear(new SolicitudPedido(clienteAprobado($this->centro, ['name' => '=HYPERLINK("x")']), [productoEn($this->centro, precio: 116)->id => 2]));
    $crear(new SolicitudPedido(clienteAprobado($this->norte), [productoEn($this->norte, precio: 50)->id => 1]));
});

function descargar(User $usuario, string $query): string
{
    $respuesta = test()->actingAs($usuario)->get('/reportes/ventas?'.$query);
    $respuesta->assertOk();

    return $respuesta->streamedContent();
}

it('exporta las ventas en CSV para Excel', function () {
    $hoy = now()->toDateString();
    $csv = descargar(User::factory()->administrador()->create(), "desde={$hoy}&hasta={$hoy}");
    $filas = array_map('str_getcsv', array_filter(explode("\n", trim(substr($csv, 3)))));

    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($filas)->toHaveCount(3)
        ->and($filas[0][0])->toBe('Folio')
        ->and(collect($filas)->pluck(15)->slice(1)->map(fn ($v) => (float) $v)->sort()->values()->all())->toBe([50.0, 232.0])
        ->and($csv)->toContain("'=HYPERLINK");

    $detalle = descargar(User::factory()->administrador()->create(), "desde={$hoy}&hasta={$hoy}&detalle=1");
    expect($detalle)->toContain('SKU');
});

it('limita a su sucursal a quien tiene alcance de sucursal y pide permiso', function () {
    $hoy = now()->toDateString();
    $rol = Rol::create(['name' => 'Gerente', 'guard_name' => 'web', 'alcance' => Alcance::Sucursal]);
    $rol->givePermissionTo([Acceso::PANEL, 'reportes.exportar']);
    $gerente = User::factory()->conRol($rol)->enSucursal($this->centro)->create();

    $csv = descargar($gerente, "desde={$hoy}&hasta={$hoy}");
    expect($csv)->toContain('Centro')->not->toContain('Norte');

    $this->actingAs($gerente)->get("/reportes/ventas?desde={$hoy}&hasta={$hoy}&sucursal={$this->norte->id}")->assertForbidden();

    $sinPermiso = Rol::create(['name' => 'Cajero', 'guard_name' => 'web']);
    $sinPermiso->givePermissionTo(Acceso::PANEL);
    $this->actingAs(User::factory()->conRol($sinPermiso)->create())->get("/reportes/ventas?desde={$hoy}&hasta={$hoy}")->assertForbidden();
});

it('no deja pedir más de un año', function () {
    $this->actingAs(User::factory()->administrador()->create())
        ->get('/reportes/ventas?desde=2024-01-01&hasta=2026-01-01')
        ->assertSessionHasErrors('hasta');
});
