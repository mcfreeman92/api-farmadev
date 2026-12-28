<?php

use App\Models\User;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Catalogo\Producto;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\EstadoCliente;
use Illuminate\Database\UniqueConstraintViolationException;

it('deja el registro de un cliente pendiente de aprobación por defecto', function () {
    $user = User::factory()->cliente()->create();
    $cliente = Cliente::create(['user_id' => $user->id])->fresh();

    expect($cliente->estado)->toBe(EstadoCliente::Pendiente)
        ->and($user->cliente?->is($cliente))->toBeTrue();
});

it('guarda una sola línea de carrito por producto', function () {
    $user = User::factory()->cliente()->create();
    $producto = Producto::factory()->create();

    CarritoItem::create(['user_id' => $user->id, 'producto_id' => $producto->id, 'cantidad' => 1]);
    CarritoItem::create(['user_id' => $user->id, 'producto_id' => $producto->id, 'cantidad' => 2]);
})->throws(UniqueConstraintViolationException::class);
