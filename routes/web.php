<?php

use App\Modules\Carrito\Http\VaciarCarritosController;
use App\Modules\Reportes\Http\ReporteVentasController;
use App\Modules\Sistema\Acceso\RolController;
use App\Modules\Sistema\Auditoria\AuditoriaController;
use App\Modules\Sistema\Configuracion\ConfiguracionController;
use App\Modules\Sistema\Usuarios\UsuarioController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'panel'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::delete('carritos', VaciarCarritosController::class)
        ->middleware(['password.confirm', 'throttle:3,1,vaciar-carritos'])
        ->name('carritos.vaciar');

    Route::get('reportes/ventas', ReporteVentasController::class)
        ->middleware(['modulo:reportes', 'throttle:10,1,reporte-ventas'])
        ->name('reportes.ventas');

    Route::prefix('sistema')->name('sistema.')->group(function () {
        Route::resource('roles', RolController::class)
            ->except('show')
            ->parameters(['roles' => 'rol']);

        Route::resource('usuarios', UsuarioController::class)
            ->except(['show', 'destroy'])
            ->parameters(['usuarios' => 'usuario']);
        Route::patch('usuarios/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])
            ->name('usuarios.estado');

        Route::get('configuraciones', [ConfiguracionController::class, 'edit'])->name('configuraciones.edit');
        Route::put('configuraciones', [ConfiguracionController::class, 'update'])->name('configuraciones.update');

        Route::get('auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
    });
});

require __DIR__.'/settings.php';
