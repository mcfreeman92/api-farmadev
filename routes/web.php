<?php

use App\Modules\Asistente\Http\AsistenteController;
use App\Modules\Carrito\Http\VaciarCarritosController;
use App\Modules\Catalogo\Http\ProductosController;
use App\Modules\Clientes\Http\AsistentesCompraController;
use App\Modules\Clientes\Http\ClientesController;
use App\Modules\Clientes\Http\ConsultoresController;
use App\Modules\Clientes\Http\HorariosRutaController;
use App\Modules\Clientes\Http\SeguimientoController;
use App\Modules\Contenido\Http\BannersLoginController;
use App\Modules\Integraciones\Http\LlavesController;
use App\Modules\Integraciones\Http\SapController;
use App\Modules\Inventario\Http\InventarioController;
use App\Modules\Lealtad\Http\LealtadPanelController;
use App\Modules\Pagos\Http\ConfiguracionDePagosController;
use App\Modules\Pedidos\Http\CalificacionesController;
use App\Modules\Pedidos\Http\FacturacionController;
use App\Modules\Pedidos\Http\PedidosController;
use App\Modules\Pedidos\Reglas\ReglasCompraController;
use App\Modules\Precios\Http\ListasPreciosController;
use App\Modules\Precios\Http\PromocionesController;
use App\Modules\Reportes\Http\ReporteVentasController;
use App\Modules\Reportes\Tablero\TableroController;
use App\Modules\Sistema\Acceso\RolController;
use App\Modules\Sistema\Archivos\ArchivosController;
use App\Modules\Sistema\Auditoria\AuditoriaController;
use App\Modules\Sistema\Configuracion\ConfiguracionController;
use App\Modules\Sistema\Marca\MarcaController;
use App\Modules\Sistema\Panel\PanelController;
use App\Modules\Sistema\Recursos\RecursosController;
use App\Modules\Sistema\Usuarios\UsuarioController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'panel'])->group(function () {
    Route::get('dashboard', TableroController::class)->name('dashboard');

    Route::post('panel/sucursal', [PanelController::class, 'elegirSucursal'])->name('panel.sucursal');
    Route::get('notificaciones', [PanelController::class, 'notificaciones'])->name('notificaciones.index');
    Route::get('notificaciones/recientes', [PanelController::class, 'recientes'])->name('notificaciones.recientes');
    Route::patch('notificaciones/{id}/leida', [PanelController::class, 'leer'])->name('notificaciones.leer');
    Route::post('notificaciones/leidas', [PanelController::class, 'leerTodas'])->name('notificaciones.leer-todas');

    Route::middleware('modulo:pedidos')->group(function () {
        Route::get('pedidos', [PedidosController::class, 'index'])->name('pedidos.index');
        Route::get('pedidos/{pedido}', [PedidosController::class, 'show'])->name('pedidos.show');
        Route::get('pedidos/{pedido}/pdf', [PedidosController::class, 'pdf'])->name('pedidos.pdf');
        Route::patch('pedidos/{pedido}/envio', [PedidosController::class, 'cambiarEnvio'])->name('pedidos.envio');
        Route::post('pedidos/{pedido}/pago', [PedidosController::class, 'confirmarPago'])->name('pedidos.pago');
        Route::post('pedidos/{pedido}/cancelar', [PedidosController::class, 'cancelar'])->name('pedidos.cancelar');
    });

    Route::middleware('modulo:catalogo')->group(function () {
        Route::get('productos', [ProductosController::class, 'index'])->name('productos.index');
        Route::get('productos/buscar', [ProductosController::class, 'buscar'])->name('productos.buscar');
        Route::get('productos/nuevo', [ProductosController::class, 'create'])->name('productos.create');
        Route::post('productos', [ProductosController::class, 'store'])->name('productos.store');
        Route::get('productos/{producto}', [ProductosController::class, 'edit'])->name('productos.edit');
        Route::post('productos/{producto}', [ProductosController::class, 'update'])->name('productos.update');
        Route::put('productos/{producto}/precios', [ProductosController::class, 'precios'])->name('productos.precios');
    });

    Route::middleware('modulo:precios')->group(function () {
        Route::get('reglas-compra/clientes', [ReglasCompraController::class, 'clientes'])->name('reglas-compra.clientes');
        Route::resource('reglas-compra', ReglasCompraController::class)->except('show')->parameters(['reglas-compra' => 'regla']);
        Route::resource('promociones', PromocionesController::class)->except('show')->parameters(['promociones' => 'promocion']);
    });

    Route::get('archivos', [ArchivosController::class, 'index'])->name('archivos.index');
    Route::post('archivos', [ArchivosController::class, 'store'])->middleware('throttle:30,1,subir-archivo')->name('archivos.store');
    Route::delete('archivos', [ArchivosController::class, 'destroy'])->name('archivos.destroy');

    Route::middleware('modulo:asistente')->group(function () {
        Route::get('asistente', [AsistenteController::class, 'index'])->name('asistente.index');
        Route::put('asistente/configuracion', [AsistenteController::class, 'configurar'])->middleware('password.confirm')->name('asistente.configurar');
        Route::post('asistente/preguntas', [AsistenteController::class, 'preguntar'])->middleware('throttle:20,1,asistente-panel')->name('asistente.preguntar');
    });

    Route::middleware(['modulo:pagos', 'password.confirm'])->prefix('pagos')->name('pagos.')->group(function () {
        Route::get('/', [ConfiguracionDePagosController::class, 'index'])->name('index');
        Route::put('{pasarela}', [ConfiguracionDePagosController::class, 'update'])->name('update');
        Route::delete('{pasarela}', [ConfiguracionDePagosController::class, 'destroy'])->name('destroy');
        Route::post('{pasarela}/prueba', [ConfiguracionDePagosController::class, 'probar'])->middleware('throttle:10,1,probar-pago')->name('probar');
    });

    Route::middleware(['modulo:integraciones', 'password.confirm'])->prefix('integraciones/sap')->name('integraciones.sap.')->group(function () {
        Route::get('/', [SapController::class, 'index'])->name('index');
        Route::put('conexion', [SapController::class, 'guardarConexion'])->name('conexion');
        Route::delete('conexion', [SapController::class, 'borrarConexion'])->name('conexion.borrar');
        Route::put('mapeo', [SapController::class, 'guardarMapeo'])->name('mapeo');
        // Hablan con SAP: pocos intentos, para no bloquear al usuario de SAP.
        Route::middleware('throttle:10,1,sap')->group(function () {
            Route::post('leer', [SapController::class, 'leer'])->name('leer');
            Route::post('vista-previa', [SapController::class, 'vistaPrevia'])->name('vista-previa');
            Route::post('importar', [SapController::class, 'importar'])->name('importar');
        });
    });

    Route::middleware(['modulo:integraciones', 'password.confirm'])->prefix('integraciones/llaves')->name('integraciones.llaves.')->group(function () {
        Route::get('/', [LlavesController::class, 'index'])->name('index');
        Route::post('/', [LlavesController::class, 'store'])->middleware('throttle:20,1,llaves')->name('store');
        Route::delete('{llave}', [LlavesController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('modulo:inventario')->group(function () {
        Route::get('inventario', [InventarioController::class, 'index'])->name('inventario.index');
        Route::get('inventario/movimientos', [InventarioController::class, 'movimientos'])->name('inventario.movimientos');
        Route::post('inventario/movimientos', [InventarioController::class, 'mover'])->name('inventario.mover');
    });

    Route::middleware('modulo:facturacion')->group(function () {
        Route::get('facturacion', [FacturacionController::class, 'index'])->name('facturacion.index');
        Route::post('facturacion/{solicitud}', [FacturacionController::class, 'atender'])->name('facturacion.atender');
        Route::get('facturacion/{solicitud}/{tipo}', [FacturacionController::class, 'archivo'])->whereIn('tipo', ['pdf', 'xml'])->name('facturacion.archivo');
    });

    Route::middleware('modulo:precios')->group(function () {
        Route::get('listas-precios/{lista}', [ListasPreciosController::class, 'show'])->name('listas-precios.show');
        Route::put('listas-precios/{lista}/productos', [ListasPreciosController::class, 'guardar'])->name('listas-precios.guardar');
        Route::delete('listas-precios/{lista}/productos/{fila}', [ListasPreciosController::class, 'quitar'])->name('listas-precios.quitar');
    });

    Route::middleware('modulo:pedidos')->group(function () {
        Route::get('calificaciones', [CalificacionesController::class, 'index'])->name('calificaciones.index');
        Route::patch('calificaciones/{calificacion}', [CalificacionesController::class, 'responder'])->name('calificaciones.responder');
    });

    Route::middleware('modulo:clientes')->group(function () {
        Route::get('rutas/{ruta}/horarios', [HorariosRutaController::class, 'edit'])->name('rutas.horarios');
        Route::get('seguimiento/en-linea', [SeguimientoController::class, 'enLinea'])->name('seguimiento.en-linea');
        Route::get('seguimiento/carritos', [SeguimientoController::class, 'carritos'])->name('seguimiento.carritos');
        Route::post('seguimiento/carritos/{cliente}/aviso', [SeguimientoController::class, 'avisarCarrito'])->middleware('throttle:30,1,aviso-carrito')->name('seguimiento.carritos.aviso');
        Route::get('seguimiento/inactivos', [SeguimientoController::class, 'inactivos'])->name('seguimiento.inactivos');
        Route::put('rutas/{ruta}/horarios', [HorariosRutaController::class, 'update'])->name('rutas.horarios.guardar');
    });

    Route::resource('consultores', ConsultoresController::class)->except(['show', 'destroy'])->parameters(['consultores' => 'consultor']);
    Route::patch('consultores/{consultor}/estado', [ConsultoresController::class, 'cambiarEstado'])->name('consultores.estado');

    Route::resource('asistentes-compra', AsistentesCompraController::class)->except('destroy')->parameters(['asistentes-compra' => 'asistente']);
    Route::controller(AsistentesCompraController::class)->prefix('asistentes-compra/{asistente}')->name('asistentes-compra.')->group(function () {
        Route::patch('estado', 'cambiarEstado')->name('estado');
        Route::put('meta', 'meta')->name('meta');
        Route::get('clientes', 'buscarClientes')->name('clientes');
        Route::post('clientes', 'asignar')->name('asignar');
        Route::delete('clientes/{cliente}', 'quitar')->withoutScopedBindings()->name('quitar');
    });

    Route::middleware('modulo:contenido')->prefix('banners-login')->name('banners-login.')->controller(BannersLoginController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{banner}', 'edit')->name('edit');
        Route::post('{banner}', 'update')->name('update');
        Route::delete('{banner}', 'destroy')->name('destroy');
        Route::patch('{banner}/activo', 'alternar')->name('alternar');
        Route::patch('{banner}/predeterminado', 'predeterminar')->name('predeterminar');
        Route::post('{banner}/mover', 'mover')->name('mover');
        Route::post('{banner}/duplicar', 'duplicar')->name('duplicar');
    });

    Route::middleware('modulo:lealtad')->prefix('lealtad')->name('lealtad.')->group(function () {
        Route::get('/', [LealtadPanelController::class, 'resumen'])->name('resumen');
        Route::post('pedidos/{pedido}/revision', [LealtadPanelController::class, 'decidirPedido'])->name('pedidos.decidir');
        Route::get('canjes', [LealtadPanelController::class, 'canjes'])->name('canjes');
        Route::get('canjes/{canje}', [LealtadPanelController::class, 'verCanje'])->name('canjes.ver');
        Route::patch('canjes/{canje}', [LealtadPanelController::class, 'cambiarCanje'])->name('canjes.estado');
        Route::get('premios/{premio}/existencias', [LealtadPanelController::class, 'existencias'])->name('existencias');
        Route::put('premios/{premio}/existencias', [LealtadPanelController::class, 'guardarExistencias'])->name('existencias.guardar');
        Route::post('clientes/{cliente}/ajuste', [LealtadPanelController::class, 'ajustar'])->name('ajuste');
    });

    Route::middleware('modulo:clientes')->group(function () {
        Route::get('clientes', [ClientesController::class, 'index'])->name('clientes.index');
        Route::get('clientes/{cliente}', [ClientesController::class, 'show'])->name('clientes.show');
        Route::put('clientes/{cliente}', [ClientesController::class, 'update'])->name('clientes.update');
        Route::post('clientes/{cliente}/revision', [ClientesController::class, 'revisar'])->name('clientes.revisar');
    });

    Route::prefix('catalogos/{recurso}')->name('recursos.')->controller(RecursosController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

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

        Route::get('marca', [MarcaController::class, 'edit'])->name('marca.edit');
        Route::get('marca/vista', [MarcaController::class, 'vista'])->middleware('throttle:120,1,vista-marca')->name('marca.vista');
        Route::post('marca', [MarcaController::class, 'update'])->name('marca.update');

        Route::get('auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
    });
});

require __DIR__.'/settings.php';
