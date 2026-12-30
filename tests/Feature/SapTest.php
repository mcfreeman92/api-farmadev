<?php

use App\Modules\Catalogo\Producto;
use App\Modules\Integraciones\Sap\ConfiguracionSap;
use App\Modules\Integraciones\Sap\Mapeo;
use App\Modules\Integraciones\Sap\SincronizarConSap;
use App\Modules\Precios\Precio;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    app(ConfiguracionSap::class)->guardarMapeo(Mapeo::desde(['lista' => 2]), 0);
    config([
        'services.sap.url' => 'https://sap.example.com:50000/b1s/v1',
        'services.sap.base_datos' => 'PRUEBA',
        'services.sap.usuario' => 'manager',
        'services.sap.contrasena' => 'secreta',
    ]);
});

it('no hace nada si SAP no está configurado', function () {
    config(['services.sap.url' => null]);
    Http::fake();

    $this->artisan('sap:sincronizar --ahora')->assertSuccessful();

    Http::assertNothingSent();
});

it('manda la sincronización a la cola', function () {
    Queue::fake();

    $this->artisan('sap:sincronizar')->assertSuccessful();

    Queue::assertPushed(SincronizarConSap::class);
});

it('trae artículos con precio y existencia de los almacenes ligados a sucursales', function () {
    $centro = Sucursal::factory()->create(['codigo_almacen' => '101']);
    $existente = Producto::factory()->create(['codigo_sap' => 'A-2', 'nombre' => 'Viejo', 'descripcion' => 'Mía']);

    Http::fake([
        '*/Login' => Http::response(['SessionId' => 'S1'], 200, ['Set-Cookie' => 'ROUTEID=.node1; path=/']),
        '*/SalesTaxCodes*' => Http::response(['value' => [['Code' => 'IVA16', 'Rate' => 16], ['Code' => 'IVA0', 'Rate' => 0]]]),
        '*/Items?$skip=200' => Http::response(['value' => [[
            'ItemCode' => 'A-2', 'ItemName' => 'Nuevo nombre', 'ArTaxCode' => 'IVA16', 'Valid' => 'tYES', 'Frozen' => 'tYES',
            'ItemPrices' => [['PriceList' => 2, 'Price' => 0]],
            'ItemWarehouseInfoCollection' => [['WarehouseCode' => '101', 'InStock' => 0]],
        ]]]),
        '*/Items?*' => Http::response([
            'value' => [[
                'ItemCode' => 'A-1', 'ItemName' => 'Paracetamol 500', 'BarCode' => '750100', 'ArTaxCode' => 'IVA0', 'Valid' => 'tYES', 'Frozen' => 'tNO',
                'ItemPrices' => [['PriceList' => 1, 'Price' => 10], ['PriceList' => 2, 'Price' => 12.5]],
                'ItemWarehouseInfoCollection' => [['WarehouseCode' => '101', 'InStock' => 30, 'Committed' => 5], ['WarehouseCode' => '999', 'InStock' => 9]],
            ]],
            'odata.nextLink' => 'Items?$skip=200',
        ]),
        '*/Logout' => Http::response([], 204),
    ]);

    $this->artisan('sap:sincronizar --ahora')->expectsOutputToContain('Artículos: 2 (nuevos: 1)')->assertSuccessful();

    $nuevo = Producto::where('codigo_sap', 'A-1')->sole();
    expect($nuevo->nombre)->toBe('Paracetamol 500')
        ->and($nuevo->activo)->toBeTrue()
        ->and((float) $nuevo->iva_tasa)->toBe(0.0)
        ->and(Precio::where('producto_id', $nuevo->id)->where('sucursal_id', $centro->id)->sole())
        ->precio->toBe('12.50')->existencia->toBe(25);

    $existente->refresh();
    expect($existente->nombre)->toBe('Nuevo nombre')
        ->and($existente->descripcion)->toBe('Mía')
        ->and($existente->activo)->toBeFalse()
        ->and((float) $existente->iva_tasa)->toBe(16.0)
        ->and(Precio::where('producto_id', $existente->id)->sole()->precio)->toBeNull();

    Http::assertSent(fn ($p) => str_ends_with($p->url(), '/Login') && $p['CompanyDB'] === 'PRUEBA');
    Http::assertSent(fn ($p) => str_ends_with($p->url(), '/Logout'));
});
