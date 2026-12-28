<?php

use App\Models\User;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;

function llenarCarritos(): void
{
    $sucursal = Sucursal::factory()->create();
    foreach ([clienteAprobado($sucursal), clienteAprobado($sucursal)] as $cliente) {
        CarritoItem::create(['user_id' => $cliente->id, 'producto_id' => productoEn($sucursal)->id, 'cantidad' => 2]);
    }
}

it('solo un administrador vacía todos los carritos y queda en la auditoría', function () {
    llenarCarritos();
    $rol = Rol::create(['name' => 'Gerente', 'guard_name' => 'web']);
    $rol->givePermissionTo([Acceso::PANEL, 'carrito.eliminar']);
    $gerente = User::factory()->conRol($rol)->create();
    $admin = User::factory()->administrador()->create();

    $this->actingAs($gerente)->withSession(['auth.password_confirmed_at' => time()])
        ->delete('/carritos', ['confirmacion' => 'VACIAR'])->assertForbidden();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->delete('/carritos', ['confirmacion' => 'otra'])->assertSessionHasErrors('confirmacion');

    expect(CarritoItem::count())->toBe(2);

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->delete('/carritos', ['confirmacion' => 'VACIAR'])->assertRedirect();

    expect(CarritoItem::count())->toBe(0);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'carritos', 'causer_id' => $admin->id]);
});

it('pide la contraseña antes de vaciar', function () {
    $admin = User::factory()->administrador()->create();

    $this->actingAs($admin)->delete('/carritos', ['confirmacion' => 'VACIAR'])->assertRedirect(route('password.confirm'));
});

it('el endpoint legado para limpiar carritos sigue sin borrar nada', function () {
    llenarCarritos();

    $this->getJson('/api/clear-expired-carts')->assertOk();

    expect(CarritoItem::count())->toBe(2);
});

it('tiene comandos para vaciar carritos y vencer puntos', function () {
    llenarCarritos();

    $this->artisan('carritos:vaciar', ['--force' => true])->assertSuccessful();
    expect(CarritoItem::count())->toBe(0);

    $cliente = clienteAprobado();
    $bolsa = Bolsa::create(['tipo' => 'general', 'nombre' => 'General']);
    app(Monedero::class)->ajustar($cliente, $bolsa, 10, 'Prueba', diasVigencia: 1);
    $this->travel(2)->days();

    $this->artisan('lealtad:vencer')->expectsOutput('Movimientos vencidos: 1')->assertSuccessful();
});
