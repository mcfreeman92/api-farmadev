<?php

namespace App\Modules\Integraciones\Sap;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Lo que hay en SAP para armar las equivalencias: campos del artículo con un
 * ejemplo, almacenes, grupos y listas de precios. Se guarda un tiempo para no
 * volver a leerlo cada vez que se abre la pantalla.
 *
 * @phpstan-type Estructura array{leida_el: string, campos: list<array{campo: string, ejemplo: string}>, almacenes: list<array{codigo: string, nombre: string, direccion: string}>, grupos: list<array{codigo: string, nombre: string}>, listas: list<array{codigo: string, nombre: string}>}
 */
final class EstructuraSap
{
    private const CACHE = 'farmadev.sap.estructura';

    public function __construct(private readonly ClienteSap $sap) {}

    /**
     * @return Estructura|null
     */
    public function guardada(): ?array
    {
        /** @var Estructura|null */
        return Cache::get(self::CACHE);
    }

    public function olvidar(): void
    {
        Cache::forget(self::CACHE);
    }

    /**
     * @return Estructura
     *
     * @throws ErrorDeSap
     */
    public function leer(): array
    {
        try {
            $estructura = [
                'leida_el' => now()->toIso8601String(),
                'campos' => $this->campos(),
                'almacenes' => $this->almacenes(),
                'grupos' => $this->lista('ItemGroups', 'Number', 'GroupName'),
                'listas' => $this->lista('PriceLists', 'PriceListNo', 'PriceListName'),
            ];
        } finally {
            $this->sap->cerrar();
        }

        Cache::put(self::CACHE, $estructura, now()->addDays(30));

        return $estructura;
    }

    /**
     * Campos sencillos de los primeros artículos, con el primer valor que
     * aparezca como ejemplo.
     *
     * @return list<array{campo: string, ejemplo: string}>
     */
    private function campos(): array
    {
        $campos = [];

        foreach ($this->sap->primeros('Items', 20) as $articulo) {
            foreach ($articulo as $campo => $valor) {
                if (preg_match(Mapeo::CAMPO_SAP, $campo) !== 1 || is_array($valor)) {
                    continue;
                }

                $ejemplo = is_scalar($valor) ? Str::limit(trim((string) $valor), 60) : '';
                $campos[$campo] = ($campos[$campo] ?? '') === '' ? $ejemplo : $campos[$campo];
            }
        }

        ksort($campos);

        return array_map(fn (string $campo, string $ejemplo) => ['campo' => $campo, 'ejemplo' => $ejemplo], array_keys($campos), $campos);
    }

    /**
     * @return list<array{codigo: string, nombre: string, direccion: string}>
     */
    private function almacenes(): array
    {
        $almacenes = [];

        foreach ($this->sap->recorrer('Warehouses', ['$select' => 'WarehouseCode,WarehouseName,Street,StreetNo,Block,ZipCode,City,State']) as $fila) {
            $direccion = [];

            foreach (['Street', 'StreetNo', 'Block', 'ZipCode', 'City', 'State'] as $parte) {
                $direccion[] = trim((string) ($fila[$parte] ?? ''));
            }

            $almacenes[] = [
                'codigo' => (string) ($fila['WarehouseCode'] ?? ''),
                'nombre' => (string) ($fila['WarehouseName'] ?? ''),
                'direccion' => implode(', ', array_filter($direccion)),
            ];
        }

        return $almacenes;
    }

    /**
     * @return list<array{codigo: string, nombre: string}>
     */
    private function lista(string $recurso, string $codigo, string $nombre): array
    {
        $filas = [];

        foreach ($this->sap->recorrer($recurso, ['$select' => "{$codigo},{$nombre}"]) as $fila) {
            $filas[] = ['codigo' => (string) ($fila[$codigo] ?? ''), 'nombre' => (string) ($fila[$nombre] ?? '')];
        }

        return $filas;
    }
}
