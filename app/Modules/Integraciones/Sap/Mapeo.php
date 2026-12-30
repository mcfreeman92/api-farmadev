<?php

namespace App\Modules\Integraciones\Sap;

/**
 * Cómo se traducen los datos de SAP a los de la tienda. Los almacenes, grupos
 * y fabricantes se ligan por código en cada sucursal, categoría y laboratorio;
 * aquí va el resto. Los valores por defecto sirven para un SAP sin campos
 * propios.
 */
final readonly class Mapeo
{
    /** Nombre válido de un campo de SAP (los propios empiezan con U_). */
    public const CAMPO_SAP = '/^[A-Za-z][A-Za-z0-9_]{0,99}$/';

    /**
     * @param  array<string, array{campo: string, solo_vacio: bool}>  $campos  destino => campo de SAP
     * @param  array<string, int>  $listas  almacén => lista de precios
     */
    public function __construct(
        public array $campos,
        public int $lista = 1,
        public array $listas = [],
        public bool $precios = true,
        public bool $existencias = true,
        public bool $restarComprometido = true,
        public bool $crearProductos = true,
        public bool $soloGruposLigados = false,
        public bool $apagarAusentes = false,
        public bool $fabricantes = false,
        public bool $promociones = false,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public static function desde(array $datos): self
    {
        $campos = [];

        foreach (CampoDestino::cases() as $destino) {
            $origen = data_get($datos, "campos.{$destino->value}.campo");

            if (is_string($origen) && preg_match(self::CAMPO_SAP, $origen) === 1) {
                $campos[$destino->value] = [
                    'campo' => $origen,
                    'solo_vacio' => (bool) data_get($datos, "campos.{$destino->value}.solo_vacio", false),
                ];
            }
        }

        if (! isset($datos['campos'])) {
            $campos[CampoDestino::CodigoBarras->value] = ['campo' => 'BarCode', 'solo_vacio' => false];
        }

        // Sin nombre no hay producto.
        $campos[CampoDestino::Nombre->value] ??= ['campo' => 'ItemName', 'solo_vacio' => false];

        $listas = [];

        foreach ((array) ($datos['listas'] ?? []) as $almacen => $lista) {
            if (is_numeric($lista) && (int) $lista > 0) {
                $listas[(string) $almacen] = (int) $lista;
            }
        }

        $opcion = fn (string $clave, bool $defecto): bool => (bool) ($datos[$clave] ?? $defecto);

        return new self(
            campos: $campos,
            lista: max(1, (int) ($datos['lista'] ?? 1)),
            listas: $listas,
            precios: $opcion('precios', true),
            existencias: $opcion('existencias', true),
            restarComprometido: $opcion('restar_comprometido', true),
            crearProductos: $opcion('crear_productos', true),
            soloGruposLigados: $opcion('solo_grupos_ligados', false),
            apagarAusentes: $opcion('apagar_ausentes', false),
            fabricantes: $opcion('fabricantes', false),
            promociones: $opcion('promociones', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function aArreglo(): array
    {
        return [
            'campos' => $this->campos,
            'lista' => $this->lista,
            'listas' => $this->listas,
            'precios' => $this->precios,
            'existencias' => $this->existencias,
            'restar_comprometido' => $this->restarComprometido,
            'crear_productos' => $this->crearProductos,
            'solo_grupos_ligados' => $this->soloGruposLigados,
            'apagar_ausentes' => $this->apagarAusentes,
            'fabricantes' => $this->fabricantes,
            'promociones' => $this->promociones,
        ];
    }

    public function listaDe(string $almacen): int
    {
        return $this->listas[$almacen] ?? $this->lista;
    }

    /**
     * Campos que se le piden a SAP por cada artículo.
     */
    public function seleccion(): string
    {
        return implode(',', array_values(array_unique([
            'ItemCode', 'ItemName', 'ArTaxCode', 'Valid', 'Frozen', 'ItemsGroupCode', 'Manufacturer',
            'ItemPrices', 'ItemWarehouseInfoCollection',
            ...array_column($this->campos, 'campo'),
        ])));
    }
}
