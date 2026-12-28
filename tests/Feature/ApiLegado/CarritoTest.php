<?php

use App\Modules\Carrito\CarritoItem;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sucursales\Sucursal;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = clienteAprobado($this->sucursal);
    Sanctum::actingAs($this->cliente);
});

it('agrega al carrito y da los totales con el motor de precios', function () {
    $producto = productoEn($this->sucursal, precio: 116);
    Promocion::factory()->volumen(3, 10)->create(['producto_id' => $producto->id]);

    $this->postJson('/api/cart-user', ['product_id' => $producto->id, 'cant' => 4])
        ->assertOk()
        ->assertJsonPath('msg', 'Producto añadido al carrito')
        ->assertJsonPath('code', 'success')
        ->assertJsonPath('product.id', $producto->id);

    // 3 piezas con 10% (313.20) + 1 a precio normal (116) = 429.20; ahorro 34.80 con IVA = 30 sin IVA.
    $this->getJson('/api/cart-user')
        ->assertOk()
        ->assertJsonPath('amount_all', 429.2)
        ->assertJsonPath('amount_save', 30)
        ->assertJsonPath('data.0.cant', 4)
        ->assertJsonPath('data.0.product_obj.all_sale', 429.2)
        ->assertJsonStructure(['data' => [['id', 'product_id', 'user_id', 'cant', 'product_obj']], 'amount_all', 'amount_save']);
});

it('suma al renglón existente', function () {
    $producto = productoEn($this->sucursal);

    $this->postJson('/api/cart-user', ['product_id' => $producto->id, 'cant' => 2]);
    $this->postJson('/api/cart-user', ['product_id' => $producto->id, 'cant' => 3]);

    expect(CarritoItem::where('user_id', $this->cliente->id)->sole()->cantidad)->toBe(5);
});

it('rechaza sin existencia, sin precio y pasando la venta máxima diaria', function () {
    $agotado = productoEn($this->sucursal, existencia: 0);
    $limitado = productoEn($this->sucursal, producto: ['venta_maxima_diaria' => 3]);
    $sinPrecio = productoEn($this->sucursal);
    Precio::where('producto_id', $sinPrecio->id)->update(['precio' => null]);

    $this->postJson('/api/cart-user', ['product_id' => $agotado->id, 'cant' => 1])
        ->assertStatus(400)->assertJsonPath('code', 'no-stock');

    $this->postJson('/api/cart-user', ['product_id' => $sinPrecio->id, 'cant' => 1])
        ->assertStatus(400)->assertJsonPath('code', 'sin-precio');

    $this->postJson('/api/cart-user', ['product_id' => $limitado->id, 'cant' => 5])
        ->assertStatus(400)
        ->assertJsonPath('code', 'limit-exceeded')
        ->assertJsonPath('msg', 'La cantidad solicitada excede el límite disponible (3) para el producto: '.$limitado->nombre.'. Se ha añadido la cantidad máxima permitida.');

    $this->postJson('/api/cart-user', ['product_id' => $limitado->id, 'cant' => 1])
        ->assertStatus(400)->assertJsonPath('code', 'limit-exceeded');

    expect(CarritoItem::where('producto_id', $limitado->id)->sole()->cantidad)->toBe(3);
});

it('ajusta la cantidad al editar y borra si queda en cero', function () {
    $producto = productoEn($this->sucursal, existencia: 10);
    $item = CarritoItem::create(['user_id' => $this->cliente->id, 'producto_id' => $producto->id, 'cantidad' => 1]);

    $this->putJson("/api/cart-user/{$item->id}", ['product_id' => $producto->id, 'cant' => 50])
        ->assertOk()->assertJsonPath('code', 'success');
    expect($item->fresh()->cantidad)->toBe(10);

    $this->putJson("/api/cart-user/{$item->id}", ['product_id' => $producto->id, 'cant' => 0])
        ->assertStatus(400)->assertJsonPath('code', 'invalid-quantity');
    expect($item->fresh())->toBeNull();
});

it('no deja tocar el carrito de otro cliente', function () {
    $otro = clienteAprobado($this->sucursal);
    $producto = productoEn($this->sucursal);
    $ajeno = CarritoItem::create(['user_id' => $otro->id, 'producto_id' => $producto->id, 'cantidad' => 1]);

    $this->deleteJson("/api/cart-user/{$ajeno->id}")
        ->assertStatus(404)
        ->assertExactJson(['msg' => 'No se encuentra ese producto en su carrito.', 'code' => 'not-found']);
    $this->putJson("/api/cart-user/{$ajeno->id}", ['product_id' => $producto->id, 'cant' => 2])
        ->assertStatus(404)->assertJsonPath('code', 'product-not-found');

    expect($ajeno->fresh())->not->toBeNull();
});

it('vacía el carrito propio', function () {
    $producto = productoEn($this->sucursal);
    CarritoItem::create(['user_id' => $this->cliente->id, 'producto_id' => $producto->id, 'cantidad' => 1]);

    $this->deleteJson('/api/cart-user-delete-all')
        ->assertOk()->assertExactJson(['msg' => 'Productos Eliminados del carrito', 'code' => 'success']);

    expect(CarritoItem::count())->toBe(0);
});

it('no vacía carritos desde la ruta pública de antes', function () {
    $producto = productoEn($this->sucursal);
    $item = CarritoItem::create(['user_id' => $this->cliente->id, 'producto_id' => $producto->id, 'cantidad' => 1]);
    $item->forceFill(['updated_at' => now()->subMonth()])->saveQuietly();

    $this->getJson('/api/clear-expired-carts')->assertOk()->assertJsonPath('code', 'no-action');

    expect(CarritoItem::count())->toBe(1);
});
