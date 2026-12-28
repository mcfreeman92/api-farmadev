<?php

use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

it('responde 404 con msg en rutas que no existen', function () {
    $this->getJson('/api/no-existe')->assertStatus(404)->assertExactJson(['msg' => 'No se encontró lo que buscas.']);
});

it('no muestra detalles internos de un error', function () {
    config(['app.debug' => false]);
    Route::middleware('api')->get('/api/prueba-falla', fn () => throw new RuntimeException('SQLSTATE secreto'));
    Sanctum::actingAs(clienteAprobado());

    $this->getJson('/api/prueba-falla')
        ->assertStatus(500)
        ->assertExactJson(['msg' => 'Ha ocurrido un error. Intenta de nuevo.']);
});

it('publica todas las rutas del contrato anterior', function () {
    $rutas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($ruta) => str_starts_with($ruta->uri(), 'api/'))
        ->map(fn ($ruta) => $ruta->methods()[0].' '.$ruta->uri());

    $contrato = [
        'POST api/ingresar', 'POST api/registrar', 'POST api/recuperar-pass', 'POST api/auth-google',
        'GET api/sucursales', 'GET api/sucursal/{id}', 'GET api/rutas', 'GET api/configuracion',
        'GET api/clear-expired-carts', 'POST api/callback-paypal', 'GET api/paypal-process/{orderId}',
        'POST api/webhook/openpay', 'GET api/user', 'GET api/perfil', 'POST api/editarperfil',
        'POST api/subir-avatar', 'POST api/apicambiar-pass', 'POST api/cambiar-pass', 'POST api/desconectar',
        'GET api/vendedor/clientes', 'GET api/noti', 'GET api/noti-unread', 'GET api/noti-read',
        'GET api/change-noti-read/{id}', 'POST api/noti-read-all', 'DELETE api/noti-delete-all',
        'GET api/notifications/{user_id}', 'PUT api/notifications/{id}', 'DELETE api/notifications/{id}',
        'DELETE api/notifications-all/{user_id}', 'GET api/fake-noti', 'GET api/metodos-pago', 'GET api/top-promo',
        'GET api/modal', 'GET api/slider', 'GET api/get-configuration-api', 'GET api/category-product',
        'GET api/laboratorios', 'GET api/product/catalogo/{cant?}', 'GET api/products-latest',
        'GET api/allproducts/productos-temporada', 'GET api/allproducts/productos-remate',
        'GET api/allproducts/productos/{cant}', 'GET api/products/{cant}', 'GET api/products-new/{cant}',
        'GET api/products-last-week/{cant}', 'GET api/products-search/{criterion}/{cant}',
        'GET api/products-by-cat-id/{id_cat}/{cant}', 'GET api/products-by-lab-id/{id_cat}/{cant}',
        'GET api/product/{id_or_slug}', 'GET api/product-promociones', 'GET api/shipping-address',
        'POST api/shipping-address', 'PUT api/shipping-address/{id}', 'DELETE api/shipping-address/{id}',
        'GET api/shipping-address-default', 'GET api/billing-address', 'POST api/billing-address',
        'PUT api/billing-address/{id}', 'DELETE api/billing-address/{id}', 'GET api/billing-address-default',
        'GET api/compra', 'POST api/compra', 'PUT api/compra/{id}', 'GET api/compra/{id}', 'DELETE api/compra/{id}',
        'GET api/compra-pdf/{id}', 'GET api/openpay-config', 'POST api/compra/payment/openpay',
        'POST api/compra/payment/transfer', 'GET api/compra/payment/verify-3ds/{transactionId}',
        'POST api/purchases', 'GET api/purchases/details/{id}', 'GET api/fav-user', 'POST api/fav-user',
        'GET api/fav-user/{id}', 'PUT api/fav-user/{id}', 'DELETE api/fav-user/{id}', 'DELETE api/fav-user-delete-all',
        'GET api/cart-user', 'POST api/cart-user', 'GET api/cart-user/{id}', 'PUT api/cart-user/{id}',
        'DELETE api/cart-user/{id}', 'DELETE api/cart-user-delete-all',
    ];

    expect($rutas->all())->toContain(...$contrato);
});
