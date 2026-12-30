<?php

namespace App\Modules\Integraciones\Sap;

use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\Producto;
use App\Modules\Inventario\Existencias;
use App\Modules\Inventario\TipoMovimiento;
use App\Modules\Precios\Precio;
use App\Modules\Sucursales\Sucursal;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Trae los artículos de SAP según el mapeo guardado en el panel. Un artículo
 * que falla se anota y no detiene a los demás. Lo que no está en el mapeo
 * (fotos, SKU, dirección web) no se toca.
 *
 * @phpstan-type Cuenta array{articulos: int, nuevos: int, omitidos: int, precios: int, laboratorios: int, apagados: int, promociones: int}
 */
final class SincronizarCatalogo
{
    /** Errores que se guardan para mostrarlos; el resto solo se cuenta. */
    public const MAX_ERRORES = 50;

    /** @var list<array{codigo: string, mensaje: string}> */
    private array $errores = [];

    /** @var array<string, true> */
    private array $fallidos = [];

    /** @var array<string, int> */
    private array $categorias = [];

    /** @var array<string, int> */
    private array $laboratorios = [];

    public function __construct(private readonly ClienteSap $sap, private readonly Existencias $existencias) {}

    /**
     * @param  (Closure(Cuenta): void)|null  $avance  cada 200 artículos
     * @return array{cuenta: Cuenta, errores: list<array{codigo: string, mensaje: string}>, fallidos: int}
     *
     * @throws ErrorDeSap
     */
    public function __invoke(Mapeo $mapeo, ?Closure $avance = null): array
    {
        $this->errores = $this->fallidos = [];
        $inicio = now()->startOfSecond();
        $cuenta = ['articulos' => 0, 'nuevos' => 0, 'omitidos' => 0, 'precios' => 0, 'laboratorios' => 0, 'apagados' => 0, 'promociones' => 0];

        if ($mapeo->fabricantes) {
            $cuenta['laboratorios'] = $this->traerLaboratorios();
        }

        $this->categorias = Categoria::query()->whereNotNull('codigo_externo')->pluck('id', 'codigo_externo')->all();
        $this->laboratorios = Laboratorio::query()->whereNotNull('codigo_fabricante')->pluck('id', 'codigo_fabricante')->all();
        $traductor = $this->traductor($mapeo);

        foreach ($this->sap->recorrer('Items', $this->consulta($mapeo)) as $articulo) {
            $datos = $traductor->traducir($articulo);

            if ($datos === null) {
                $cuenta['omitidos']++;

                continue;
            }

            try {
                $resultado = DB::transaction(fn () => $this->guardar($datos, $mapeo));
            } catch (Throwable $error) {
                $this->anotar($datos['codigo'], $error);

                continue;
            }

            if ($resultado === null) {
                $cuenta['omitidos']++;

                continue;
            }

            $cuenta['articulos']++;
            $cuenta['nuevos'] += $resultado ? 1 : 0;
            $cuenta['precios'] += count($datos['sucursales']);

            if ($avance !== null && $cuenta['articulos'] % 200 === 0) {
                $avance($cuenta);
            }
        }

        // Solo si SAP mandó artículos: una respuesta vacía no debe vaciar la tienda.
        if ($mapeo->apagarAusentes && $cuenta['articulos'] > 0) {
            $cuenta['apagados'] = $this->apagarAusentes($inicio->toDateTimeString());
        }

        return ['cuenta' => $cuenta, 'errores' => $this->errores, 'fallidos' => count($this->fallidos)];
    }

    /**
     * @throws ErrorDeSap
     */
    public function traductor(Mapeo $mapeo): TraductorDeArticulo
    {
        $tasas = [];

        foreach ($this->sap->recorrer('SalesTaxCodes', ['$select' => 'Code,Rate']) as $codigo) {
            $tasas[(string) ($codigo['Code'] ?? '')] = (float) ($codigo['Rate'] ?? 0);
        }

        return new TraductorDeArticulo(
            $mapeo,
            $tasas,
            Sucursal::query()->whereNotNull('codigo_almacen')->pluck('id', 'codigo_almacen')->all(),
        );
    }

    /**
     * @return array<string, string>
     *
     * @throws ErrorDeSap
     */
    public function consulta(Mapeo $mapeo): array
    {
        $consulta = ['$select' => $mapeo->seleccion()];

        if (! $mapeo->soloGruposLigados) {
            return $consulta;
        }

        $grupos = Categoria::query()->whereNotNull('codigo_externo')->pluck('codigo_externo')
            ->filter(fn ($codigo) => is_numeric($codigo))
            ->map(fn ($codigo) => 'ItemsGroupCode eq '.(int) $codigo);

        if ($grupos->isEmpty()) {
            throw new ErrorDeSap('Pediste solo los grupos ligados, pero ninguna categoría tiene su grupo de SAP.');
        }

        return [...$consulta, '$filter' => $grupos->implode(' or ')];
    }

    /**
     * @param  array{codigo: string, activo: bool, iva_tasa: float|null, campos: array<string, string|int|float>, grupo: string|null, fabricante: string|null, sucursales: array<int, array{precio: float|null, existencia: int}>}  $datos
     * @return bool|null si es nuevo; null si se omitió
     */
    private function guardar(array $datos, Mapeo $mapeo): ?bool
    {
        $codigo = $datos['codigo'];
        // Un producto dado de alta a mano con el mismo SKU se liga en lugar de duplicarse.
        $producto = Producto::withTrashed()->where('codigo_sap', $codigo)->first()
            ?? Producto::withTrashed()->whereNull('codigo_sap')->where('sku', $codigo)->first();
        $nuevo = $producto === null;

        if ($nuevo && ! $mapeo->crearProductos) {
            return null;
        }

        $producto ??= new Producto(['sku' => $this->skuLibre($codigo), 'slug' => $this->slugLibre((string) $datos['campos']['nombre'])]);

        foreach ($datos['campos'] as $campo => $valor) {
            if (($mapeo->campos[$campo]['solo_vacio'] ?? false) && filled($producto->getAttribute($campo))) {
                continue;
            }

            $producto->setAttribute($campo, $valor);
        }

        $producto->fill([
            'codigo_sap' => $codigo,
            'iva_tasa' => $datos['iva_tasa'] ?? $producto->iva_tasa ?? 0,
            'activo' => $datos['activo'],
            'laboratorio_id' => $this->laboratorios[$datos['fabricante'] ?? ''] ?? $producto->laboratorio_id,
            'sap_actualizado_en' => now(),
        ])->save();

        $this->categorizar($producto, $datos['grupo']);

        foreach ($datos['sucursales'] as $sucursal => $valores) {
            if ($mapeo->precios) {
                Precio::query()->updateOrCreate(['producto_id' => $producto->id, 'sucursal_id' => $sucursal], ['precio' => $valores['precio']]);
            }

            if ($mapeo->existencias) {
                $this->existencias->mover($producto->id, $sucursal, TipoMovimiento::Sincronizacion, $valores['existencia'], 'SAP');
            }
        }

        return $nuevo;
    }

    /**
     * Cambia la categoría que viene de SAP y respeta las puestas a mano.
     */
    private function categorizar(Producto $producto, ?string $grupo): void
    {
        $categoria = $this->categorias[$grupo ?? ''] ?? null;

        if ($categoria === null) {
            return;
        }

        $producto->categorias()->detach(array_values(array_diff($this->categorias, [$categoria])));
        $producto->categorias()->syncWithoutDetaching([$categoria]);
    }

    /**
     * Da de alta los fabricantes que falten; los que ya están conservan su
     * nombre y su logo.
     */
    private function traerLaboratorios(): int
    {
        $nuevos = 0;

        foreach ($this->sap->recorrer('Manufacturers', ['$select' => 'Code,ManufacturerName']) as $fabricante) {
            $codigo = trim((string) ($fabricante['Code'] ?? ''));
            $nombre = trim((string) ($fabricante['ManufacturerName'] ?? ''));

            if ($codigo === '' || $codigo === '-1' || $nombre === '' || Laboratorio::withTrashed()->where('codigo_fabricante', $codigo)->exists()) {
                continue;
            }

            $laboratorio = Laboratorio::query()->whereNull('codigo_fabricante')->where('nombre', $nombre)->first();

            if ($laboratorio === null) {
                $laboratorio = new Laboratorio(['nombre' => Str::limit($nombre, 150, ''), 'activo' => true]);
                $nuevos++;
            }

            $laboratorio->fill(['codigo_fabricante' => $codigo])->save();
        }

        return $nuevos;
    }

    private function apagarAusentes(string $inicio): int
    {
        return Producto::query()
            ->whereNotNull('codigo_sap')
            ->whereNotIn('codigo_sap', array_map(strval(...), array_keys($this->fallidos)))
            ->where('activo', true)
            ->where(fn ($q) => $q->whereNull('sap_actualizado_en')->orWhere('sap_actualizado_en', '<', $inicio))
            ->update(['activo' => false]);
    }

    private function anotar(string $codigo, Throwable $error): void
    {
        $this->fallidos[$codigo] = true;

        if (count($this->errores) >= self::MAX_ERRORES) {
            return;
        }

        report($error);
        $this->errores[] = [
            'codigo' => $codigo,
            // El mensaje de la base trae la consulta completa: solo va al log.
            'mensaje' => $error instanceof QueryException ? 'La base no aceptó los datos (repetidos o fuera de rango).' : Str::limit($error->getMessage(), 200),
        ];
    }

    private function skuLibre(string $codigo): string
    {
        return Producto::withTrashed()->where('sku', $codigo)->exists() ? Str::limit('SAP-'.$codigo, 60, '') : $codigo;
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
