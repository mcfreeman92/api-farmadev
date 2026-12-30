<?php

use App\Models\User;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\Producto;
use App\Modules\Integraciones\EstadoImportacion;
use App\Modules\Integraciones\Importacion;
use App\Modules\Integraciones\Sap\ConfiguracionSap;
use App\Modules\Integraciones\Sap\ImportarDeSap;
use App\Modules\Integraciones\Sap\SincronizarConSap;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->admin = User::factory()->administrador()->create();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
});

function conexionSap(array $cambios = []): array
{
    return ['url' => 'https://sap.example.com:50000/b1s/v1', 'base_datos' => 'PRUEBA', 'usuario' => 'tienda', 'contrasena' => 'clave-falsa', 'ca' => '', ...$cambios];
}

function mapeoSap(array $cambios = []): array
{
    return [
        'campos' => ['nombre' => ['campo' => 'ItemName', 'solo_vacio' => false]],
        'lista' => 1, 'cada_minutos' => 0, 'almacenes' => [], 'grupos' => [],
        'precios' => true, 'existencias' => true, 'restar_comprometido' => true, 'crear_productos' => true,
        'solo_grupos_ligados' => false, 'apagar_ausentes' => false, 'fabricantes' => false, 'promociones' => false,
        ...$cambios,
    ];
}

function articuloSap(string $codigo, array $cambios = []): array
{
    return [
        'ItemCode' => $codigo, 'ItemName' => "Artículo {$codigo}", 'ArTaxCode' => 'IVA16', 'Valid' => 'tYES', 'Frozen' => 'tNO',
        'ItemsGroupCode' => 101, 'Manufacturer' => 7, 'U_Presenta' => 'Caja con 20', 'U_Piezas' => 24,
        'ItemPrices' => [['PriceList' => 1, 'Price' => 10], ['PriceList' => 2, 'Price' => 15]],
        'ItemWarehouseInfoCollection' => [['WarehouseCode' => '01', 'InStock' => 30, 'Committed' => 5], ['WarehouseCode' => '02', 'InStock' => 8, 'Committed' => 0]],
        ...$cambios,
    ];
}

/** SAP de mentira: cada recurso con sus filas. */
function sapFalso(array $recursos): void
{
    $todos = ['SalesTaxCodes' => [['Code' => 'IVA16', 'Rate' => 16]], ...$recursos];
    Http::fake(function ($peticion) use ($todos) {
        $recurso = basename((string) parse_url($peticion->url(), PHP_URL_PATH));

        return match ($recurso) {
            'Login' => Http::response(['SessionId' => 'S1']),
            'Logout' => Http::response([], 204),
            default => isset($todos[$recurso]) ? Http::response(['value' => $todos[$recurso]]) : Http::response([], 404),
        };
    });
}

it('guarda la conexión cifrada y no la manda al navegador', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap())->assertSessionHasNoErrors();

    expect(config('services.sap.contrasena'))->toBe('clave-falsa')
        ->and(DB::table('sap_configuracion')->value('conexion'))->not->toContain('clave-falsa')
        ->and(json_encode(Cache::get('farmadev.sap')))->not->toContain('clave-falsa')
        ->and(DB::table('activity_log')->where('log_name', 'integraciones')->pluck('properties')->implode(''))->not->toContain('clave-falsa');
    $this->get(route('integraciones.sap.index'))->assertOk()->assertDontSee('clave-falsa')
        ->assertInertia(fn ($p) => $p->component('integraciones/sap')->where('conexion.contrasena_guardada', true));
});

it('pide otra vez la contraseña si cambia el servidor', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    $this->put(route('integraciones.sap.conexion'), conexionSap(['usuario' => 'otro', 'contrasena' => '']))->assertSessionHasNoErrors();
    expect(config('services.sap.usuario'))->toBe('otro')->and(config('services.sap.contrasena'))->toBe('clave-falsa');

    $this->put(route('integraciones.sap.conexion'), conexionSap(['url' => 'https://ajeno.example.com/b1s/v1', 'contrasena' => '']))->assertSessionHasErrors('contrasena');
    expect(config('services.sap.url'))->toContain('sap.example.com');
});

it('rechaza direcciones que no son de un SAP', function (string $url) {
    $this->put(route('integraciones.sap.conexion'), conexionSap(['url' => $url]))->assertSessionHasErrors('url');
})->with(['http://sap.example.com/b1s/v1', 'https://localhost/b1s/v1', 'https://127.0.0.1:50000/b1s/v1', 'https://169.254.169.254/b1s/v1', 'https://a:b@sap.example.com/b1s/v1', 'https://sap.example.com/otra']);

it('lee la estructura de SAP y avisa si no lo acepta, sin reintentar la contraseña', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    sapFalso([
        'Items' => [articuloSap('A-1')],
        'Warehouses' => [['WarehouseCode' => '01', 'WarehouseName' => 'Centro', 'Street' => 'Calle 1', 'City' => 'Puebla']],
        'ItemGroups' => [['Number' => 101, 'GroupName' => 'Genéricos']],
        'PriceLists' => [['PriceListNo' => 1, 'PriceListName' => 'Público']],
    ]);

    $this->post(route('integraciones.sap.leer'))->assertInertiaFlash('toast.type', 'success');
    $this->get(route('integraciones.sap.index'))->assertInertia(fn ($p) => $p
        ->where('estructura.almacenes.0.direccion', 'Calle 1, Puebla')
        ->where('estructura.campos', fn ($campos) => collect($campos)->contains(['campo' => 'U_Presenta', 'ejemplo' => 'Caja con 20'])
            && ! collect($campos)->contains('campo', 'ItemPrices')));
});

it('no reintenta un inicio de sesión rechazado', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    Http::fake(['*' => Http::response(['error' => []], 401)]);

    $this->post(route('integraciones.sap.leer'))->assertInertiaFlash('toast.type', 'error');
    Http::assertSentCount(1);
});

it('guarda las equivalencias y liga o crea sucursales y categorías', function () {
    $centro = Sucursal::factory()->create(['codigo_almacen' => '02']);
    $norte = Sucursal::factory()->create(['codigo_almacen' => '01']);
    Cache::put('farmadev.sap.estructura', [
        'leida_el' => now()->toIso8601String(), 'campos' => [], 'listas' => [],
        'almacenes' => [['codigo' => '03', 'nombre' => 'Sur', 'direccion' => 'Calle 9']],
        'grupos' => [['codigo' => '101', 'nombre' => 'Genéricos']],
    ]);

    // Intercambia los almacenes de dos sucursales y crea la tercera.
    $this->put(route('integraciones.sap.mapeo'), mapeoSap([
        'cada_minutos' => 60,
        'almacenes' => [
            ['codigo' => '01', 'destino' => (string) $centro->id, 'lista' => '2'],
            ['codigo' => '02', 'destino' => (string) $norte->id, 'lista' => ''],
            ['codigo' => '03', 'destino' => 'crear', 'lista' => ''],
        ],
        'grupos' => [['codigo' => '101', 'destino' => 'crear']],
    ]))->assertSessionHasNoErrors();

    expect($centro->refresh()->codigo_almacen)->toBe('01')->and($norte->refresh()->codigo_almacen)->toBe('02')
        ->and(Sucursal::where('codigo_almacen', '03')->sole()->direccion)->toBe('Calle 9')
        ->and(Categoria::where('codigo_externo', '101')->sole()->nombre)->toBe('Genéricos')
        ->and(app(ConfiguracionSap::class)->mapeo()->listaDe('01'))->toBe(2)
        ->and(app(ConfiguracionSap::class)->mapeo()->listaDe('02'))->toBe(1)
        ->and(config('services.sap.cada_minutos'))->toBe(60);
});

it('valida las equivalencias', function (array $cambios, string $error) {
    $sucursal = Sucursal::factory()->create();
    $cambios = json_decode(str_replace('SUC', (string) $sucursal->id, json_encode($cambios)), true);
    $this->put(route('integraciones.sap.mapeo'), mapeoSap($cambios))->assertSessionHasErrors($error);
})->with([
    'sin nombre' => [['campos' => ['nombre' => ['campo' => '']]], 'campos.nombre.campo'],
    'campo con consulta' => [['campos' => ['nombre' => ['campo' => 'ItemName&$filter=1']]], 'campos.nombre.campo'],
    'destino ajeno' => [['campos' => ['nombre' => ['campo' => 'ItemName'], 'codigo_sap' => ['campo' => 'X']]], 'campos'],
    'sucursal repetida' => [['almacenes' => [['codigo' => '01', 'destino' => 'SUC'], ['codigo' => '02', 'destino' => 'SUC']]], 'almacenes.1.destino'],
    'sucursal inexistente' => [['almacenes' => [['codigo' => '01', 'destino' => '9999']]], 'almacenes.0.destino'],
    'frecuencia' => [['cada_minutos' => 7], 'cada_minutos'],
]);

it('importa con las equivalencias: campos, listas por almacén, categoría y laboratorio', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    $uno = Sucursal::factory()->create();
    $dos = Sucursal::factory()->create();
    $manual = Categoria::factory()->create();
    $anterior = Categoria::factory()->create(['codigo_externo' => '100']);
    $genericos = Categoria::factory()->create();
    $existente = Producto::factory()->create(['sku' => 'A-1', 'codigo_sap' => null, 'nombre' => 'Mío', 'presentacion' => null]);
    $existente->categorias()->attach([$manual->id, $anterior->id]);

    $this->put(route('integraciones.sap.mapeo'), mapeoSap([
        'campos' => [
            'nombre' => ['campo' => 'ItemName', 'solo_vacio' => true],
            'presentacion' => ['campo' => 'U_Presenta', 'solo_vacio' => true],
            'piezas_por_caja' => ['campo' => 'U_Piezas', 'solo_vacio' => false],
        ],
        'almacenes' => [['codigo' => '01', 'destino' => (string) $uno->id, 'lista' => '2'], ['codigo' => '02', 'destino' => (string) $dos->id, 'lista' => '']],
        'grupos' => [['codigo' => '101', 'destino' => (string) $genericos->id]],
        'fabricantes' => true, 'restar_comprometido' => false,
    ]))->assertSessionHasNoErrors();
    sapFalso([
        'Items' => [articuloSap('A-1'), articuloSap('A-2', ['Manufacturer' => -1])],
        'Manufacturers' => [['Code' => -1, 'ManufacturerName' => '- Sin fabricante -'], ['Code' => 7, 'ManufacturerName' => 'Lab Siete']],
    ]);

    $this->post(route('integraciones.sap.importar'))->assertRedirect();

    $existente->refresh();
    expect($existente->codigo_sap)->toBe('A-1')->and($existente->nombre)->toBe('Mío')
        ->and($existente->presentacion)->toBe('Caja con 20')->and($existente->piezas_por_caja)->toBe(24)
        ->and($existente->laboratorio->nombre)->toBe('Lab Siete')
        ->and($existente->categorias()->pluck('categorias.id')->sort()->values()->all())->toBe([$manual->id, $genericos->id])
        ->and(Producto::where('codigo_sap', 'A-2')->sole()->laboratorio_id)->toBeNull()
        ->and(Laboratorio::where('codigo_fabricante', '-1')->exists())->toBeFalse();
    expect(Precio::where('producto_id', $existente->id)->where('sucursal_id', $uno->id)->sole())->precio->toBe('15.00')->existencia->toBe(30);
    expect(Precio::where('producto_id', $existente->id)->where('sucursal_id', $dos->id)->sole())->precio->toBe('10.00')->existencia->toBe(8);

    $importacion = Importacion::sole();
    expect($importacion->estado)->toBe(EstadoImportacion::Terminada)->and($importacion->user_id)->toBe($this->admin->id)
        ->and($importacion->cuenta)->toMatchArray(['articulos' => 2, 'nuevos' => 1, 'laboratorios' => 1]);
});

it('un artículo que falla no detiene a los demás y queda en el historial', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    $this->put(route('integraciones.sap.mapeo'), mapeoSap(['apagar_ausentes' => true]));
    $ausente = Producto::factory()->create(['codigo_sap' => 'VIEJO', 'activo' => true]);
    $fallido = Producto::factory()->create(['codigo_sap' => 'MALO', 'activo' => true]);
    $manual = Producto::factory()->create(['codigo_sap' => null, 'activo' => true]);
    Producto::saving(fn (Producto $p) => $p->codigo_sap === 'MALO' ? throw new RuntimeException('No se puede') : null);
    sapFalso(['Items' => [articuloSap('MALO'), articuloSap('BUENO')]]);

    app(ImportarDeSap::class)();

    $importacion = Importacion::sole();
    expect($importacion->estado)->toBe(EstadoImportacion::ConErrores)
        ->and($importacion->errores)->toBe([['codigo' => 'MALO', 'mensaje' => 'No se puede']])
        ->and($importacion->cuenta['apagados'])->toBe(1)
        ->and($ausente->refresh()->activo)->toBeFalse()
        ->and($fallido->refresh()->activo)->toBeTrue()
        ->and($manual->refresh()->activo)->toBeTrue()
        ->and(Producto::where('codigo_sap', 'BUENO')->exists())->toBeTrue();
});

it('una respuesta vacía de SAP no apaga la tienda', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    $this->put(route('integraciones.sap.mapeo'), mapeoSap(['apagar_ausentes' => true]));
    $producto = Producto::factory()->create(['codigo_sap' => 'A-1', 'activo' => true]);
    sapFalso(['Items' => []]);

    app(ImportarDeSap::class)();
    expect($producto->refresh()->activo)->toBeTrue();
});

it('puede limitarse a los grupos ligados y no crear productos', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    Categoria::factory()->create(['codigo_externo' => '101']);
    $this->put(route('integraciones.sap.mapeo'), mapeoSap(['solo_grupos_ligados' => true, 'crear_productos' => false, 'grupos' => []]));
    sapFalso(['Items' => [articuloSap('A-1')]]);

    app(ImportarDeSap::class)();
    expect(Producto::count())->toBe(0)->and(Importacion::sole()->cuenta['omitidos'])->toBe(1);
    Http::assertSent(fn ($p) => str_contains(urldecode($p->url()), '$filter=ItemsGroupCode eq 101'));
});

it('la vista previa no cambia nada', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    $sucursal = Sucursal::factory()->create(['codigo_almacen' => '01', 'nombre' => 'Centro']);
    sapFalso(['Items' => [articuloSap('A-1')]]);

    $this->post(route('integraciones.sap.vista-previa'))
        ->assertInertiaFlash('vistaPrevia.0.campos.nombre', 'Artículo A-1')
        ->assertInertiaFlash('vistaPrevia.0.sucursales.0', ['nombre' => 'Centro', 'precio' => 10, 'existencia' => 25]);
    expect(Producto::count())->toBe(0)->and(Importacion::count())->toBe(0);
});

it('trae las promociones vigentes y quita las que terminaron, sin tocar las del panel', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    $sucursal = Sucursal::factory()->create(['codigo_almacen' => '01']);
    $this->put(route('integraciones.sap.mapeo'), mapeoSap(['promociones' => true]));
    $manual = Promocion::factory()->create(['origen' => 'manual']);
    $vieja = Promocion::factory()->create(['origen' => 'sap', 'codigo_externo' => 'P0']);
    $fechas = ['U_SO1_FECHADESDE' => now()->subDay()->toDateString(), 'U_SO1_FECHAHASTA' => now()->addDay()->toDateString(), 'U_SO1_JERARQUIA' => 3];
    Http::fake(function ($p) use ($fechas) {
        $url = urldecode($p->url());
        $filas = match (true) {
            str_contains($url, 'Login') => null,
            str_contains($url, '/U_SO1_01PROMOCION') => [
                ['Code' => 'P1', 'Name' => 'Volumen', 'U_SO1_TIPO' => 'DV', 'U_SO1_PROMOCION' => 1, ...$fechas],
                ['Code' => 'P2', 'Name' => '3x2', 'U_SO1_TIPO' => 'AB', 'U_SO1_PROMOCION' => 2, ...$fechas],
                ['Code' => 'P3', 'Name' => 'Vencida', 'U_SO1_TIPO' => 'DX', 'U_SO1_PROMOCION' => 3, ...$fechas, 'U_SO1_FECHAHASTA' => '2020-01-01'],
            ],
            str_contains($url, 'PROMODESVOLES') => [['U_SO1_CANTIDAD' => 5, 'U_SO1_PORCENTAJEDESC' => 10], ['U_SO1_CANTIDAD' => 10, 'U_SO1_PORCENTAJEDESC' => 20]],
            str_contains($url, 'PROMOAXB') => [['U_SO1_PIEZASTOTALES' => 3, 'U_SO1_PIEZASAPAGAR' => 2]],
            str_contains($url, 'PROMOSUCURSAL') && str_contains($url, 'eq 1 ') => [['U_SO1_SUCURSAL' => '01']],
            str_contains($url, 'PROMOARTICULO') => [['U_SO1_ARTICULO' => 'A-1']],
            str_contains($url, '/Items') => [articuloSap('A-1')],
            default => [],
        };

        return Http::response($filas === null ? ['SessionId' => 'S1'] : ['value' => $filas]);
    });

    app(ImportarDeSap::class)();
    app(ImportarDeSap::class)();

    $promos = Promocion::where('origen', 'sap')->orderBy('id')->get();
    expect($promos)->toHaveCount(3)
        ->and($promos[0])->sucursal_id->toBe($sucursal->id)->cantidad_minima->toBe(5)->descuento->toBe('10.00')->jerarquia->toBe(3)
        ->and($promos[2])->tipo->toBe(TipoPromocion::AxB)->sucursal_id->toBeNull()->piezas_lleva->toBe(3)
        ->and(Promocion::find($manual->id))->not->toBeNull()
        ->and(Promocion::find($vieja->id))->toBeNull();
});

it('no corre dos veces a la vez y cierra las que se quedaron a medias', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    sapFalso(['Items' => []]);
    $candado = Cache::lock(ImportarDeSap::CANDADO, 60);
    $candado->get();
    expect(fn () => app(ImportarDeSap::class)())->toThrow('Ya hay una importación');
    $candado->release();

    $colgada = Importacion::create(['origen' => 'sap', 'estado' => EstadoImportacion::Corriendo]);
    app(ImportarDeSap::class)();
    expect($colgada->refresh()->estado)->toBe(EstadoImportacion::Fallida);
});

it('nunca sigue una página a otro servidor', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    Http::fake([
        '*/Login' => Http::response(['SessionId' => 'S1']),
        '*/SalesTaxCodes*' => Http::response(['value' => []]),
        '*/Items*' => Http::response(['value' => [], 'odata.nextLink' => 'https://ajeno.example.com/b1s/v1/Items?$skip=20']),
        '*' => Http::response([]),
    ]);

    expect(fn () => app(ImportarDeSap::class)())->toThrow('otra dirección')
        ->and(Importacion::sole()->estado)->toBe(EstadoImportacion::Fallida);
    Http::assertNotSent(fn ($p) => str_contains($p->url(), 'ajeno'));
});

it('no se cae si cambió la APP_KEY', function () {
    $this->put(route('integraciones.sap.conexion'), conexionSap());
    Crypt::swap(new Encrypter(random_bytes(32), 'AES-256-CBC'));
    app(ConfiguracionSap::class)->aplicar();

    expect(config('services.sap.contrasena'))->toBeNull()->and(app(ConfiguracionSap::class)->ilegible())->toBeTrue();
});

it('pide permiso, alcance global y confirmar la contraseña', function () {
    Queue::fake();
    $this->withSession(['auth.password_confirmed_at' => 0])->get(route('integraciones.sap.index'))->assertRedirect(route('password.confirm'));

    $rol = Rol::create(['name' => 'Lector', 'guard_name' => 'web', 'alcance' => 'global']);
    $rol->givePermissionTo([Acceso::PANEL, 'integraciones.ver']);
    $this->actingAs(User::factory()->conRol($rol)->create())->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('integraciones.sap.index'))->assertOk();
    $this->put(route('integraciones.sap.conexion'), conexionSap())->assertForbidden();
    $this->put(route('integraciones.sap.mapeo'), mapeoSap())->assertForbidden();
    foreach (['leer', 'vista-previa', 'importar'] as $ruta) {
        $this->post(route("integraciones.sap.{$ruta}"))->assertForbidden();
    }

    $deSucursal = Rol::create(['name' => 'De sucursal', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $deSucursal->givePermissionTo([Acceso::PANEL, 'integraciones.ver', 'integraciones.editar']);
    $this->actingAs(User::factory()->conRol($deSucursal)->create(['sucursal_id' => Sucursal::factory()->create()->id]))->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('integraciones.sap.index'))->assertForbidden();
    Queue::assertNotPushed(SincronizarConSap::class);
});
