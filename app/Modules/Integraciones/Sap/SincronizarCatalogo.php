<?php

namespace App\Modules\Integraciones\Sap;

use App\Modules\Catalogo\Producto;
use App\Modules\Inventario\Existencias;
use App\Modules\Inventario\TipoMovimiento;
use App\Modules\Precios\Precio;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Trae de SAP los artículos con su precio y existencia por almacén. Cada
 * sucursal se liga a su almacén con el campo "código de almacén".
 *
 * Solo toca lo que viene de SAP: código, nombre, código de barras, IVA,
 * precio de la lista configurada, existencia y si está activo. Fotos,
 * descripciones, categorías y promociones se manejan en el panel.
 */
final class SincronizarCatalogo
{
    public function __construct(private readonly ClienteSap $sap, private readonly Existencias $existencias) {}

    /**
     * @return array{articulos: int, nuevos: int, precios: int}
     */
    public function __invoke(): array
    {
        $almacenes = Sucursal::query()->whereNotNull('codigo_almacen')->pluck('id', 'codigo_almacen')->all();
        $tasas = $this->tasasDeIva();
        $lista = (int) config('services.sap.lista_precios', 1);
        $cuenta = ['articulos' => 0, 'nuevos' => 0, 'precios' => 0];

        try {
            $articulos = $this->sap->recorrer('Items', [
                '$select' => 'ItemCode,ItemName,BarCode,ArTaxCode,Valid,Frozen,ItemPrices,ItemWarehouseInfoCollection',
            ]);

            foreach ($articulos as $articulo) {
                $codigo = trim((string) ($articulo['ItemCode'] ?? ''));

                if ($codigo === '') {
                    continue;
                }

                DB::transaction(function () use ($articulo, $codigo, $almacenes, $tasas, $lista, &$cuenta) {
                    $producto = Producto::withTrashed()->where('codigo_sap', $codigo)->first();
                    $nuevo = ! $producto instanceof Producto;
                    $producto ??= new Producto([
                        'codigo_sap' => $codigo,
                        'sku' => $this->skuLibre($codigo),
                        'slug' => $this->slugLibre((string) ($articulo['ItemName'] ?? $codigo)),
                    ]);

                    $producto->fill([
                        'nombre' => Str::limit(trim((string) ($articulo['ItemName'] ?? $codigo)), 250, ''),
                        'codigo_barras' => filled($articulo['BarCode'] ?? null) ? Str::limit((string) $articulo['BarCode'], 60, '') : $producto->codigo_barras,
                        'iva_tasa' => $tasas[(string) ($articulo['ArTaxCode'] ?? '')] ?? $producto->iva_tasa ?? 0,
                        'activo' => ($articulo['Valid'] ?? 'tYES') === 'tYES' && ($articulo['Frozen'] ?? 'tNO') !== 'tYES',
                        'sap_actualizado_en' => now(),
                    ])->save();

                    $precio = collect((array) ($articulo['ItemPrices'] ?? []))->firstWhere('PriceList', $lista);

                    foreach ((array) ($articulo['ItemWarehouseInfoCollection'] ?? []) as $almacen) {
                        $sucursal = $almacenes[(string) data_get($almacen, 'WarehouseCode')] ?? null;

                        if ($sucursal === null) {
                            continue;
                        }

                        Precio::query()->updateOrCreate(
                            ['producto_id' => $producto->id, 'sucursal_id' => $sucursal],
                            ['precio' => is_numeric(data_get($precio, 'Price')) && (float) data_get($precio, 'Price') > 0 ? round((float) data_get($precio, 'Price'), 2) : null],
                        );
                        $this->existencias->mover(
                            $producto->id,
                            $sucursal,
                            TipoMovimiento::Sincronizacion,
                            max(0, (int) floor((float) data_get($almacen, 'InStock', 0) - (float) data_get($almacen, 'Committed', 0))),
                            'SAP',
                        );
                        $cuenta['precios']++;
                    }

                    $cuenta['articulos']++;
                    $cuenta['nuevos'] += $nuevo ? 1 : 0;
                });
            }
        } finally {
            $this->sap->cerrar();
        }

        activity('integraciones')->withProperties($cuenta)->log('Sincronización con SAP');

        return $cuenta;
    }

    /**
     * @return array<string, float>
     */
    private function tasasDeIva(): array
    {
        $tasas = [];

        foreach ($this->sap->recorrer('SalesTaxCodes', ['$select' => 'Code,Rate']) as $codigo) {
            $tasas[(string) ($codigo['Code'] ?? '')] = (float) ($codigo['Rate'] ?? 0);
        }

        return $tasas;
    }

    private function skuLibre(string $codigo): string
    {
        $sku = Str::limit($codigo, 60, '');

        return Producto::withTrashed()->where('sku', $sku)->exists() ? Str::limit('SAP-'.$codigo, 60, '') : $sku;
    }

    private function slugLibre(string $nombre): string
    {
        $base = Str::limit(Str::slug($nombre) ?: 'producto', 180, '');
        $slug = $base;

        for ($i = 2; Producto::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
