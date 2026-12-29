<?php

use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\PrincipioActivo;
use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Precio;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

it('relaciona un producto con su laboratorio, categorías y principios activos en orden', function () {
    $producto = Producto::factory()->create();
    $producto->categorias()->attach(Categoria::factory()->count(2)->create());
    $producto->principiosActivos()->attach([
        PrincipioActivo::create(['nombre' => 'Paracetamol'])->id => ['orden' => 2],
        PrincipioActivo::create(['nombre' => 'Cafeína'])->id => ['orden' => 1],
    ]);

    $producto->load(['laboratorio', 'categorias', 'principiosActivos']);

    expect($producto->laboratorio)->not->toBeNull()
        ->and($producto->categorias)->toHaveCount(2)
        ->and($producto->principiosActivos->pluck('nombre')->all())->toBe(['Cafeína', 'Paracetamol']);
});

it('trae el precio de la sucursal del cliente sin una consulta por producto', function () {
    $norte = Sucursal::factory()->create();
    $sur = Sucursal::factory()->create();

    Producto::factory()->count(15)->create()->each(function (Producto $producto) use ($norte, $sur) {
        Precio::factory()->for($producto)->for($norte)->create(['precio' => 100]);
        Precio::factory()->for($producto)->for($sur)->create(['precio' => 200]);
    });

    DB::enableQueryLog();
    $productos = Producto::query()->activos()->conSucursal($norte)->with('laboratorio')->get();
    $precios = $productos->map(fn (Producto $producto) => $producto->precioEnSucursal?->precio);
    $consultas = count(DB::getQueryLog());

    expect($consultas)->toBe(3)
        ->and($precios->unique()->values()->all())->toBe(['100.00']);
});

it('no repite el precio de un producto en la misma sucursal', function () {
    $precio = Precio::factory()->create();

    Precio::factory()->create(['producto_id' => $precio->producto_id, 'sucursal_id' => $precio->sucursal_id]);
})->throws(UniqueConstraintViolationException::class);

it('no expone el costo del producto al convertirlo en arreglo', function () {
    expect(Producto::factory()->create(['costo' => 50])->toArray())->not->toHaveKey('costo');
});

it('conserva un producto borrado para los pedidos que lo tienen', function () {
    $producto = Producto::factory()->create();
    $producto->delete();

    expect(Producto::find($producto->id))->toBeNull()
        ->and(Producto::withTrashed()->find($producto->id))->not->toBeNull();
});
