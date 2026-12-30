<?php

namespace App\Modules\Integraciones\Sap;

use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Trae las promociones vigentes de las tablas del complemento de punto de
 * venta SO1 (U_SO1_*). No son parte de SAP estándar: por eso vienen apagadas.
 *
 * Las que ya no están vigentes en SAP se quitan de la tienda; las creadas en
 * el panel no se tocan. Nada se quita si la lectura falla a la mitad.
 */
final class SincronizarPromociones
{
    public function __construct(private readonly ClienteSap $sap) {}

    /**
     * @return int promociones que quedaron en la tienda (una por producto y sucursal)
     *
     * @throws ErrorDeSap
     */
    public function __invoke(): int
    {
        $almacenes = Sucursal::query()->whereNotNull('codigo_almacen')->pluck('id', 'codigo_almacen')->all();
        $hoy = now()->toDateString();
        $filas = [];

        foreach ($this->sap->recorrer('U_SO1_01PROMOCION', [
            '$select' => 'Code,Name,U_SO1_FECHADESDE,U_SO1_FECHAHASTA,U_SO1_TIPO,U_SO1_PROMOCION,U_SO1_JERARQUIA',
        ]) as $promo) {
            $desde = $this->fecha($promo['U_SO1_FECHADESDE'] ?? null);
            $hasta = $this->fecha($promo['U_SO1_FECHAHASTA'] ?? null);
            $id = $promo['U_SO1_PROMOCION'] ?? null;

            if ($desde === null || $hasta === null || $desde > $hoy || $hasta < $hoy || ! is_numeric($id)) {
                continue;
            }

            $beneficios = $this->beneficios((string) ($promo['U_SO1_TIPO'] ?? ''), (int) $id);
            $sucursales = $beneficios === [] ? [] : $this->sucursales((int) $id, $almacenes);

            if ($sucursales === []) {
                continue;
            }

            $codigo = Str::limit((string) ($promo['Code'] ?? $id), 60, '');

            foreach ($this->productos((int) $id, (string) ($promo['Code'] ?? '')) as $producto) {
                foreach ($sucursales as $sucursal) {
                    foreach ($beneficios as $beneficio) {
                        $fila = [
                            'nombre' => Str::limit(trim((string) ($promo['Name'] ?? '')) ?: $codigo, 250, ''),
                            'producto_id' => $producto,
                            'sucursal_id' => $sucursal,
                            'jerarquia' => max(0, (int) ($promo['U_SO1_JERARQUIA'] ?? 0)),
                            'inicia_el' => $desde,
                            'termina_el' => $hasta,
                            'origen' => 'sap',
                            'codigo_externo' => $codigo,
                            ...$beneficio,
                        ];
                        $filas[$this->llave($codigo, $producto, $sucursal, $beneficio['cantidad_minima'])] = $fila;
                    }
                }
            }
        }

        DB::transaction(function () use ($filas) {
            $pendientes = $filas;

            Promocion::query()->where('origen', 'sap')->lazyById()->each(function (Promocion $actual) use (&$pendientes) {
                $llave = $this->llave((string) $actual->codigo_externo, $actual->producto_id, $actual->sucursal_id, $actual->cantidad_minima);

                if (isset($pendientes[$llave])) {
                    $actual->update($pendientes[$llave]);
                    unset($pendientes[$llave]);
                } else {
                    $actual->delete();
                }
            });

            foreach ($pendientes as $fila) {
                Promocion::query()->create($fila);
            }
        });

        return count($filas);
    }

    /**
     * @return list<array{tipo: TipoPromocion, descuento: float, cantidad_minima: int, piezas_lleva: int|null, piezas_paga: int|null}>
     */
    private function beneficios(string $tipo, int $id): array
    {
        $filtro = ['$filter' => 'U_SO1_PROMOCION eq '.$id];
        $beneficios = [];

        if ($tipo === 'DX') {
            foreach ($this->sap->primeros('U_SO1_01PROMODESPOR', 1, ['$select' => 'U_SO1_DESCUENTO1', ...$filtro]) as $fila) {
                $beneficios[] = $this->beneficio(TipoPromocion::Normal, (float) ($fila['U_SO1_DESCUENTO1'] ?? 0));
            }
        }

        if ($tipo === 'DV') {
            foreach ($this->sap->recorrer('U_SO1_01PROMODESVOLES', ['$select' => 'U_SO1_CANTIDAD,U_SO1_PORCENTAJEDESC', ...$filtro]) as $fila) {
                $beneficios[] = $this->beneficio(TipoPromocion::Volumen, (float) ($fila['U_SO1_PORCENTAJEDESC'] ?? 0), (int) ($fila['U_SO1_CANTIDAD'] ?? 0));
            }
        }

        if ($tipo === 'AB') {
            foreach ($this->sap->primeros('U_SO1_01PROMOAXB', 1, ['$select' => 'U_SO1_PIEZASTOTALES,U_SO1_PIEZASAPAGAR', ...$filtro]) as $fila) {
                $lleva = (int) ($fila['U_SO1_PIEZASTOTALES'] ?? 0);
                $paga = (int) ($fila['U_SO1_PIEZASAPAGAR'] ?? 0);

                if ($paga > 0 && $lleva > $paga) {
                    $beneficios[] = [...$this->beneficio(TipoPromocion::AxB, 0), 'piezas_lleva' => $lleva, 'piezas_paga' => $paga];
                }
            }
        }

        return array_values(array_filter($beneficios, fn (array $b) => $b['cantidad_minima'] > 0
            && ($b['tipo'] === TipoPromocion::AxB || ($b['descuento'] > 0 && $b['descuento'] <= 100))));
    }

    /**
     * @return array{tipo: TipoPromocion, descuento: float, cantidad_minima: int, piezas_lleva: int|null, piezas_paga: int|null}
     */
    private function beneficio(TipoPromocion $tipo, float $descuento, int $minima = 1): array
    {
        return ['tipo' => $tipo, 'descuento' => round($descuento, 2), 'cantidad_minima' => $minima, 'piezas_lleva' => null, 'piezas_paga' => null];
    }

    /**
     * Sucursales de la promoción; [null] si aplica a todas.
     *
     * @param  array<string, int>  $almacenes
     * @return list<int|null>
     */
    private function sucursales(int $id, array $almacenes): array
    {
        $sucursales = [];
        $todas = true;

        foreach ($this->sap->recorrer('U_SO1_01PROMOSUCURSAL', [
            '$select' => 'U_SO1_SUCURSAL',
            '$filter' => "U_SO1_PROMOCION eq {$id} and U_SO1_ACTIVO eq 'Y'",
        ]) as $fila) {
            $todas = false;
            $sucursal = $almacenes[(string) ($fila['U_SO1_SUCURSAL'] ?? '')] ?? null;

            if ($sucursal !== null) {
                $sucursales[] = $sucursal;
            }
        }

        return $todas ? [null] : array_values(array_unique($sucursales));
    }

    /**
     * Productos de la promoción: por fabricante o, si no tiene, uno por uno.
     *
     * @return list<int>
     */
    private function productos(int $id, string $codigo): array
    {
        $fabricantes = $this->columna('U_SO1_01PROMOARTIFABR', 'U_SO1_FABRICANTE', 'U_SO1_PROMOCION eq '.$id);

        if ($fabricantes !== []) {
            return array_values(Producto::query()
                ->whereIn('laboratorio_id', Laboratorio::query()->whereIn('codigo_fabricante', $fabricantes)->select('id'))
                ->pluck('id')->all());
        }

        $articulos = $this->columna('U_SO1_01PROMOARTICULO', 'U_SO1_ARTICULO', "U_SO1_PROMOCION eq {$id} or U_SO1_PROMOCADENA eq '".str_replace("'", "''", $codigo)."'");
        $productos = [];

        foreach (array_chunk($articulos, 500) as $grupo) {
            array_push($productos, ...Producto::query()->whereIn('codigo_sap', $grupo)->pluck('id')->all());
        }

        return $productos;
    }

    /**
     * @return list<string>
     */
    private function columna(string $tabla, string $campo, string $filtro): array
    {
        $valores = [];

        foreach ($this->sap->recorrer($tabla, ['$select' => $campo, '$filter' => $filtro]) as $fila) {
            $valores[] = trim((string) ($fila[$campo] ?? ''));
        }

        return array_values(array_unique(array_filter($valores, fn (string $v) => $v !== '')));
    }

    private function llave(string $codigo, int $producto, ?int $sucursal, int $minima): string
    {
        return "{$codigo}|{$producto}|{$sucursal}|{$minima}";
    }

    private function fecha(mixed $valor): ?string
    {
        try {
            return is_string($valor) && $valor !== '' ? Carbon::parse($valor)->toDateString() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
