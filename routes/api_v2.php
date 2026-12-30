<?php

use App\Modules\ApiV2\Http\Controllers\CarritoController;
use App\Modules\ApiV2\Http\Controllers\CheckoutController;
use App\Modules\ApiV2\Http\Controllers\ClientesAsignadosController;
use App\Modules\ApiV2\Http\Controllers\PagosController;
use App\Modules\ApiV2\Http\Controllers\PedidosController;
use App\Modules\ApiV2\Http\Controllers\ProductosController;
use App\Modules\ApiV2\Http\Controllers\SesionesController;
use App\Modules\Asistente\Http\AsistenteTiendaController;
use App\Modules\Clientes\Http\ActividadController;
use App\Modules\Contenido\Http\BannersPublicosController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v2
|--------------------------------------------------------------------------
|
| Para fronts nuevos. Contrato en docs/api-v2.yaml. Errores como
| application/problem+json con un campo `codigo` estable.
|
*/

Route::post('/sesiones', [SesionesController::class, 'crear'])->middleware('throttle:10,1,v2-sesion');
Route::get('/banners-acceso', [BannersPublicosController::class, 'v2'])->middleware('throttle:api');

Route::middleware(['auth:sanctum', 'legado.operar', 'throttle:api'])->group(function () {
    Route::delete('/sesiones', [SesionesController::class, 'cerrar']);
    Route::get('/yo', [SesionesController::class, 'yo']);
    Route::get('/clientes-asignados', ClientesAsignadosController::class);
    Route::post('/asistente', AsistenteTiendaController::class)->middleware(['modulo:asistente', 'throttle:15,1,v2-asistente']);
    Route::post('/actividad', ActividadController::class)->middleware('throttle:30,1,v2-actividad');

    Route::get('/productos', [ProductosController::class, 'index']);
    Route::get('/productos/{slug}', [ProductosController::class, 'show']);

    Route::get('/carrito', [CarritoController::class, 'show']);
    Route::delete('/carrito', [CarritoController::class, 'vaciar']);
    Route::put('/carrito/renglones', [CarritoController::class, 'fijar'])->middleware('puede.comprar');

    Route::post('/checkout/cotizacion', [CheckoutController::class, 'cotizar'])->middleware('puede.comprar');
    Route::post('/checkout/pedidos', [CheckoutController::class, 'crear'])->middleware(['puede.comprar', 'throttle:20,1,v2-pedido']);

    Route::get('/pedidos', [PedidosController::class, 'index']);
    Route::get('/pedidos/{folio}', [PedidosController::class, 'show']);
    Route::get('/pedidos/{folio}/pdf', [PedidosController::class, 'pdf'])->middleware('throttle:30,1,v2-pdf');
    Route::put('/pedidos/{folio}/calificacion', [PedidosController::class, 'calificar'])->middleware('throttle:20,1,v2-calificar');
    Route::post('/pedidos/{folio}/factura', [PedidosController::class, 'solicitarFactura'])->middleware('throttle:10,1,v2-factura');
    Route::get('/pedidos/{folio}/factura/{tipo}', [PedidosController::class, 'factura'])->whereIn('tipo', ['pdf', 'xml'])->middleware('throttle:30,1,v2-factura-archivo');
    Route::post('/pedidos/{folio}/pagos', [PagosController::class, 'iniciar'])->middleware(['puede.comprar', 'throttle:10,1,v2-pago']);
    Route::post('/pedidos/{folio}/pagos/{id}/confirmar', [PagosController::class, 'confirmar'])->whereNumber('id')->middleware(['puede.comprar', 'throttle:30,1,v2-confirmar-pago']);
});
