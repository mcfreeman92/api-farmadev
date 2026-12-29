<?php

use App\Modules\Carrito\Favorito;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->cliente = clienteAprobado();
    Sanctum::actingAs($this->cliente);
});

it('agrega, lista y quita favoritos', function () {
    $producto = productoEn($this->cliente->sucursal);

    $this->postJson('/api/fav-user', ['product_id' => $producto->id])
        ->assertOk()
        ->assertJsonPath('msg', 'Producto añadido a favorito')
        ->assertJsonPath('id.product_id', $producto->id);
    $this->postJson('/api/fav-user', ['product_id' => $producto->id])->assertOk();

    expect(Favorito::count())->toBe(1);

    $this->getJson('/api/fav-user')
        ->assertOk()
        ->assertJsonPath('data.0.product_obj.id', $producto->id)
        ->assertJsonPath('data.0.product_obj.isFavorite', true);

    $this->deleteJson('/api/fav-user/'.Favorito::sole()->id)->assertOk()->assertExactJson(['msg' => 'Producto Eliminado de Favoritos']);
});

it('no borra favoritos de otro cliente', function () {
    $ajeno = Favorito::create(['user_id' => clienteAprobado()->id, 'producto_id' => productoEn($this->cliente->sucursal)->id]);

    $this->deleteJson("/api/fav-user/{$ajeno->id}")->assertStatus(404);
    $this->putJson("/api/fav-user/{$ajeno->id}", ['product_id' => $ajeno->producto_id])->assertStatus(404);
    $this->deleteJson('/api/fav-user-delete-all')->assertOk()->assertExactJson(['msg' => 'Productos Eliminados']);

    expect($ajeno->fresh())->not->toBeNull();
});
