<?php

namespace App\Modules\Integraciones\Sap;

/**
 * Convierte un artículo de SAP en los datos de un producto, sin tocar la
 * base: lo usan la importación y la vista previa, así las dos dan lo mismo.
 */
final readonly class TraductorDeArticulo
{
    /**
     * @param  array<string, float>  $tasas  código de impuesto => porcentaje
     * @param  array<string, int>  $almacenes  código de almacén => sucursal
     */
    public function __construct(private Mapeo $mapeo, private array $tasas, private array $almacenes) {}

    /**
     * @param  array<string, mixed>  $articulo
     * @return array{codigo: string, activo: bool, iva_tasa: float|null, campos: array<string, string|int|float>, grupo: string|null, fabricante: string|null, sucursales: array<int, array{precio: float|null, existencia: int}>}|null
     */
    public function traducir(array $articulo): ?array
    {
        $codigo = $this->texto($articulo['ItemCode'] ?? null);

        if ($codigo === null || mb_strlen($codigo) > 60) {
            return null;
        }

        $campos = [];

        foreach ($this->mapeo->campos as $destino => $origen) {
            $valor = CampoDestino::from($destino)->convertir($articulo[$origen['campo']] ?? null);

            if ($valor !== null) {
                $campos[$destino] = $valor;
            }
        }

        $campos[CampoDestino::Nombre->value] ??= $this->texto($articulo['ItemName'] ?? null) ?? $codigo;
        $fabricante = $this->texto($articulo['Manufacturer'] ?? null);

        return [
            'codigo' => $codigo,
            'activo' => ($articulo['Valid'] ?? 'tYES') === 'tYES' && ($articulo['Frozen'] ?? 'tNO') !== 'tYES',
            'iva_tasa' => $this->tasas[$this->texto($articulo['ArTaxCode'] ?? null) ?? ''] ?? null,
            'campos' => $campos,
            'grupo' => $this->texto($articulo['ItemsGroupCode'] ?? null),
            // En SAP, -1 significa "sin fabricante".
            'fabricante' => $fabricante === '-1' ? null : $fabricante,
            'sucursales' => $this->sucursales($articulo),
        ];
    }

    /**
     * @param  array<string, mixed>  $articulo
     * @return array<int, array{precio: float|null, existencia: int}>
     */
    private function sucursales(array $articulo): array
    {
        $precios = [];

        foreach ((array) ($articulo['ItemPrices'] ?? []) as $precio) {
            $monto = data_get($precio, 'Price');
            $precios[(int) data_get($precio, 'PriceList')] = is_numeric($monto) && $monto > 0 ? round((float) $monto, 2) : null;
        }

        $sucursales = [];

        foreach ((array) ($articulo['ItemWarehouseInfoCollection'] ?? []) as $almacen) {
            $codigo = $this->texto(data_get($almacen, 'WarehouseCode')) ?? '';

            if (! isset($this->almacenes[$codigo])) {
                continue;
            }

            $existencia = (float) data_get($almacen, 'InStock', 0);

            if ($this->mapeo->restarComprometido) {
                $existencia -= (float) data_get($almacen, 'Committed', 0);
            }

            $sucursales[$this->almacenes[$codigo]] = [
                'precio' => $precios[$this->mapeo->listaDe($codigo)] ?? null,
                'existencia' => max(0, (int) floor($existencia)),
            ];
        }

        return $sucursales;
    }

    private function texto(mixed $valor): ?string
    {
        $texto = is_scalar($valor) ? trim((string) $valor) : '';

        return $texto === '' ? null : $texto;
    }
}
