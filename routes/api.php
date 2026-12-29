<?php

use App\Modules\ApiLegado\Http\Controllers\CarritoController;
use App\Modules\ApiLegado\Http\Controllers\CatalogoController;
use App\Modules\ApiLegado\Http\Controllers\ContenidoController;
use App\Modules\ApiLegado\Http\Controllers\CuentaController;
use App\Modules\ApiLegado\Http\Controllers\DireccionesController;
use App\Modules\ApiLegado\Http\Controllers\FavoritosController;
use App\Modules\ApiLegado\Http\Controllers\NotificacionesController;
use App\Modules\ApiLegado\Http\Controllers\PedidosController;
use App\Modules\ApiLegado\Http\Controllers\PendienteController;
use App\Modules\ApiLegado\Http\Controllers\SucursalesController;
use App\Modules\ApiLegado\Http\Controllers\VendedorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API legado
|--------------------------------------------------------------------------
|
| La unión de las rutas de los cuatro backends anteriores, con los mismos
| métodos, parámetros y respuestas, para que los fronts actuales sigan
| funcionando sin cambios. Ver docs/api-legado.md. Los fronts nuevos usan
| /api/v2 (docs/api-v2.yaml).
|
*/

// Públicas
Route::post('/ingresar', [CuentaController::class, 'ingresar']);
Route::post('/registrar', [CuentaController::class, 'registrar'])->middleware('throttle:10,1');
Route::post('/recuperar-pass', [CuentaController::class, 'recuperarPass']);
Route::post('/restablecer-pass', [CuentaController::class, 'restablecerPass'])->middleware('throttle:10,1');
Route::post('/auth-google', [CuentaController::class, 'google'])->middleware('throttle:10,1');
Route::get('/sucursales', [SucursalesController::class, 'index']);
Route::get('/sucursal/{id}', [SucursalesController::class, 'show']);
Route::get('/rutas', [SucursalesController::class, 'rutas']);
Route::get('/configuracion', [ContenidoController::class, 'configuracionDimefa']);
Route::get('/clear-expired-carts', [CarritoController::class, 'limpiarVencidos']);

// Pagos: llegan con el módulo de pagos (fase 4), con firma en los webhooks.
Route::post('/callback-paypal', PendienteController::class);
Route::get('/paypal-process/{orderId}', PendienteController::class);
Route::post('/webhook/openpay', PendienteController::class);

Route::middleware(['auth:sanctum', 'legado.operar'])->group(function () {
    // Cuenta
    Route::get('/user', [CuentaController::class, 'user']);
    Route::get('/perfil', [CuentaController::class, 'perfil']);
    Route::post('/editarperfil', [CuentaController::class, 'editarPerfil']);
    Route::post('/subir-avatar', [CuentaController::class, 'subirAvatar']);
    Route::post('/apicambiar-pass', [CuentaController::class, 'cambiarPass']);
    Route::post('/cambiar-pass', [CuentaController::class, 'cambiarPass']);
    Route::post('/desconectar', [CuentaController::class, 'desconectar']);

    // Vendedor que compra a nombre de un cliente
    Route::get('/vendedor/clientes', [VendedorController::class, 'clientes']);

    // Notificaciones
    Route::get('/noti', [NotificacionesController::class, 'todas']);
    Route::get('/noti-unread', [NotificacionesController::class, 'sinLeer']);
    Route::get('/noti-read', [NotificacionesController::class, 'leidas']);
    Route::get('/change-noti-read/{id}', [NotificacionesController::class, 'marcarLeida']);
    Route::post('/noti-read-all', [NotificacionesController::class, 'marcarTodas']);
    Route::delete('/noti-delete-all', [NotificacionesController::class, 'borrarTodas']);
    Route::get('/notifications/{user_id}', [NotificacionesController::class, 'lista']);
    Route::put('/notifications/{id}', [NotificacionesController::class, 'cambiarEstado']);
    Route::delete('/notifications/{id}', [NotificacionesController::class, 'borrar']);
    Route::delete('/notifications-all/{user_id}', [NotificacionesController::class, 'borrarLista']);

    // Contenido y configuración
    Route::get('/fake-noti', [ContenidoController::class, 'notificacionesCompra']);
    Route::get('/metodos-pago', [ContenidoController::class, 'metodosPago']);
    Route::get('/top-promo', [ContenidoController::class, 'barraPromocion']);
    Route::get('/modal', [ContenidoController::class, 'modal']);
    Route::get('/slider', [ContenidoController::class, 'slider']);
    Route::get('/get-configuration-api', [ContenidoController::class, 'configuracion']);

    // Catálogo
    Route::get('/category-product', [CatalogoController::class, 'categorias']);
    Route::get('/laboratorios', [CatalogoController::class, 'laboratorios']);
    Route::get('/product/catalogo/{cant?}', PendienteController::class);
    Route::get('/products-latest', [CatalogoController::class, 'recientes12']);
    Route::get('/allproducts/productos-temporada', [CatalogoController::class, 'temporada']);
    Route::get('/allproducts/productos-remate', [CatalogoController::class, 'remate']);
    Route::get('/allproducts/productos/{cant}', [CatalogoController::class, 'todos']);
    Route::get('/products/{cant}', [CatalogoController::class, 'index']);
    Route::get('/products-new/{cant}', [CatalogoController::class, 'nuevos']);
    Route::get('/products-last-week/{cant}', [CatalogoController::class, 'ultimaSemana']);
    Route::get('/products-search/{criterion}/{cant}', [CatalogoController::class, 'buscar']);
    Route::get('/products-by-cat-id/{id_cat}/{cant}', [CatalogoController::class, 'porCategoria']);
    Route::get('/products-by-lab-id/{id_cat}/{cant}', [CatalogoController::class, 'porLaboratorio']);
    Route::get('/product/{id_or_slug}', [CatalogoController::class, 'mostrar']);
    Route::get('/product-promociones', [CatalogoController::class, 'promociones']);

    // Direcciones de envío y datos fiscales
    foreach (['shipping-address' => 'envio', 'billing-address' => 'facturacion'] as $ruta => $tipo) {
        Route::get("/{$ruta}", [DireccionesController::class, 'index'])->defaults('tipo', $tipo);
        Route::post("/{$ruta}", [DireccionesController::class, 'store'])->defaults('tipo', $tipo);
        Route::put("/{$ruta}/{id}", [DireccionesController::class, 'update'])->defaults('tipo', $tipo);
        Route::delete("/{$ruta}/{id}", [DireccionesController::class, 'destroy'])->defaults('tipo', $tipo);
        Route::get("/{$ruta}-default", [DireccionesController::class, 'predeterminada'])->defaults('tipo', $tipo);
    }

    // Pedidos (consulta). Crear, editar, cancelar y PDF: fase 4.
    Route::get('/compra', [PedidosController::class, 'index']);
    Route::get('/compra/{id}', [PedidosController::class, 'show'])->whereNumber('id');
    Route::post('/purchases', [PedidosController::class, 'buscar']);
    Route::get('/purchases/details/{id}', [PedidosController::class, 'show']);
    Route::post('/compra', PendienteController::class);
    Route::put('/compra/{id}', PendienteController::class);
    Route::delete('/compra/{id}', PendienteController::class);
    Route::get('/compra-pdf/{id}', PendienteController::class);
    Route::get('/openpay-config', PendienteController::class);
    Route::post('/compra/payment/openpay', PendienteController::class);
    Route::post('/compra/payment/transfer', PendienteController::class);
    Route::get('/compra/payment/verify-3ds/{transactionId}', PendienteController::class);

    // Favoritos y carrito
    Route::apiResource('/fav-user', FavoritosController::class)->parameters(['fav-user' => 'id']);
    Route::delete('/fav-user-delete-all', [FavoritosController::class, 'destroyAll']);
    Route::apiResource('/cart-user', CarritoController::class)->parameters(['cart-user' => 'id']);
    Route::delete('/cart-user-delete-all', [CarritoController::class, 'destroyAll']);
});
