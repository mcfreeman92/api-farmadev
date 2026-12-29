<?php

use App\Modules\Catalogo\Producto;
use App\Modules\Pedidos\Pedido;
use App\Modules\Precios\Promocion;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;

it('arma datos de prueba realistas y se puede correr dos veces', function () {
    $this->seed(DatabaseSeeder::class);
    $productos = Producto::count();
    $pedidos = Pedido::count();

    $this->seed(DemoSeeder::class);

    expect($productos)->toBeGreaterThan(20)
        ->and(Producto::count())->toBe($productos)
        ->and(Pedido::count())->toBe($pedidos)
        ->and(Promocion::pluck('tipo')->map->value->unique()->sort()->values()->all())->toBe(['axb', 'normal', 'volumen']);

    // Los totales de cada pedido cuadran con sus líneas.
    Pedido::with('lineas')->get()->each(function (Pedido $pedido) {
        expect((float) $pedido->total)->toEqualWithDelta($pedido->lineas->sum(fn ($l) => (float) $l->total), 0.01);
    });
});

it('en producción no siembra datos de prueba', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->seed(DatabaseSeeder::class);

    expect(Producto::count())->toBe(0);
});
