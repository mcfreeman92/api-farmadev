<?php

use App\Modules\Integraciones\Api\IntegracionController;
use App\Modules\Integraciones\Api\PreciosController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API de integración
|--------------------------------------------------------------------------
|
| Para que un sistema externo (un robot, un ERP) administre el catálogo.
| Entra con llaves propias que se crean en el panel, no con usuarios.
| Contrato en docs/api-integracion.md.
|
*/

Route::get('/', [IntegracionController::class, 'estado']);
Route::get('/precios', [PreciosController::class, 'listar']);
Route::post('/precios/lote', [PreciosController::class, 'lote']);

// El código va al final y admite diagonales: hay SKU que las llevan.
Route::post('/productos/{codigo}/imagen', [IntegracionController::class, 'imagen'])->where('codigo', '.+');
Route::post('/{recurso}/lote', [IntegracionController::class, 'lote']);
Route::get('/{recurso}', [IntegracionController::class, 'listar']);
Route::get('/{recurso}/{codigo}', [IntegracionController::class, 'mostrar'])->where('codigo', '.+');
Route::put('/{recurso}/{codigo}', [IntegracionController::class, 'guardar'])->where('codigo', '.+');
Route::delete('/{recurso}/{codigo}', [IntegracionController::class, 'eliminar'])->where('codigo', '.+');
