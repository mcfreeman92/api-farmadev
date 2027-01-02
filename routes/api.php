<?php

use App\Modules\ApiLegado\Http\Controllers\CarritoController;
use App\Modules\ApiLegado\Http\Controllers\CatalogoController;
use App\Modules\ApiLegado\Http\Controllers\CompraController;
use App\Modules\ApiLegado\Http\Controllers\ContenidoController;
use App\Modules\ApiLegado\Http\Controllers\CuentaController;
use App\Modules\ApiLegado\Http\Controllers\DireccionesController;
use App\Modules\ApiLegado\Http\Controllers\FavoritosController;
use App\Modules\ApiLegado\Http\Controllers\NotificacionesController;
use App\Modules\ApiLegado\Http\Controllers\PdfController;
use App\Modules\ApiLegado\Http\Controllers\PedidosController;
use App\Modules\ApiLegado\Http\Controllers\SucursalesController;
use App\Modules\ApiLegado\Http\Controllers\VendedorController;
use App\Modules\Clientes\Http\ActividadController;
use App\Modules\Contenido\Http\BannersPublicosController;
use App\Modules\Lealtad\Http\LealtadController;
use App\Modules\Pagos\Http\AvisosDePasarelaController;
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
Route::post('/registrar', [CuentaController::class, 'registrar'])->middleware('throttle:10,1,registro');
Route::post('/recuperar-pass', [CuentaController::class, 'recuperarPass']);
Route::post('/restablecer-pass', [CuentaController::class, 'restablecerPass'])->middleware('throttle:10,1,restablecer');
Route::post('/auth-google', [CuentaController::class, 'google'])->middleware('throttle:10,1,google');
Route::get('/sucursales', [SucursalesController::class, 'index']);
Route::get('/sucursal/{id}', [SucursalesController::class, 'show']);
Route::get('/rutas', [SucursalesController::class, 'rutas']);
Route::get('/login-banners', BannersPublicosController::class);
Route::get('/configuracion', [ContenidoController::class, 'configuracionDimefa']);
Route::get('/clear-expired-carts', [CarritoController::class, 'limpiarVencidos']);

// Avisos de las pasarelas (autenticados por firma o usuario y contraseña).
Route::post('/callback-paypal', [AvisosDePasarelaController::class, 'paypal']);
Route::post('/webhook/openpay', [AvisosDePasarelaController::class, 'openpay']);
Route::get('/paypal-process/{orderId}', [AvisosDePasarelaController::class, 'ordenPayPal'])->middleware('throttle:30,1,orden-paypal');

Route::middleware(['auth:sanctum', 'legado.operar'])->group(function () {
    // Cuenta
    Route::get('/user', [CuentaController::class, 'user']);
    Route::get('/perfil', [CuentaController::class, 'perfil']);
    Route::post('/editarperfil', [CuentaController::class, 'editarPerfil']);
    Route::post('/subir-avatar', [CuentaController::class, 'subirAvatar']);
    Route::post('/apicambiar-pass', [CuentaController::class, 'cambiarPass']);
    Route::post('/cambiar-pass', [CuentaController::class, 'cambiarPass']);
    Route::post('/desconectar', [CuentaController::class, 'desconectar']);

    // Actividad para "clientes en tiempo real" (ruta nueva, opcional)
    Route::post('/actividad', ActividadController::class)->middleware('throttle:30,1,actividad');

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
    Route::get('/product/catalogo/{cant?}', [PdfController::class, 'catalogo'])->middleware('throttle:5,1,catalogo-pdf');
    Route::get('/promociones/catalogo-pdf', [PdfController::class, 'ofertas'])->middleware('throttle:5,1,ofertas-pdf');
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

    // Pedidos
    Route::get('/compra', [PedidosController::class, 'index']);
    Route::get('/compra/{id}', [PedidosController::class, 'show'])->whereNumber('id');
    Route::post('/purchases', [PedidosController::class, 'buscar']);
    Route::get('/purchases/details/{id}', [PedidosController::class, 'show']);
    Route::post('/compra', [CompraController::class, 'store'])->middleware(['puede.comprar', 'throttle:20,1,compra']);
    Route::put('/compra/{id}', [CompraController::class, 'sinCambios']);
    Route::delete('/compra/{id}', [CompraController::class, 'sinCambios']);
    Route::get('/compra-pdf/{id}', [PdfController::class, 'pedido'])->middleware('throttle:30,1,compra-pdf');
    Route::get('/openpay-config', [CompraController::class, 'configuracionOpenPay']);
    Route::post('/compra/payment/openpay', [CompraController::class, 'pagarConTarjeta'])->middleware(['puede.comprar', 'throttle:10,1,pago-tarjeta']);
    Route::post('/compra/payment/transfer', [CompraController::class, 'pagarConTransferencia'])->middleware(['puede.comprar', 'throttle:20,1,pago-transferencia']);
    Route::get('/compra/payment/verify-3ds/{transactionId}', [CompraController::class, 'verificar3ds'])->middleware('puede.comprar');

    // Favoritos y carrito
    Route::apiResource('/fav-user', FavoritosController::class)->parameters(['fav-user' => 'id']);
    Route::delete('/fav-user-delete-all', [FavoritosController::class, 'destroyAll']);
    Route::apiResource('/cart-user', CarritoController::class)->parameters(['cart-user' => 'id'])->middlewareFor(['store', 'update'], 'puede.comprar');
    Route::delete('/cart-user-delete-all', [CarritoController::class, 'destroyAll']);

    // Lealtad (rutas de Luin)
    Route::prefix('lealtad')->middleware('modulo:lealtad')->group(function () {
        Route::get('/bolsas', [LealtadController::class, 'bolsas']);
        Route::get('/premios', [LealtadController::class, 'premios']);
        Route::get('/movimientos', [LealtadController::class, 'movimientos']);
        Route::get('/canjes', [LealtadController::class, 'canjes']);
        Route::post('/canjes', [LealtadController::class, 'canjear'])->middleware(['puede.comprar', 'throttle:10,1,canjes']);
        Route::post('/canjes/{id}/cancelar', [LealtadController::class, 'cancelar'])->whereNumber('id');
        Route::get('/simular', [LealtadController::class, 'simular']);
        Route::get('/pedido/{id}', [LealtadController::class, 'pedido'])->whereNumber('id');
    });
});
