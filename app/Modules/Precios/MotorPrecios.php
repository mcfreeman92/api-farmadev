<?php

namespace App\Modules\Precios;

use App\Modules\Catalogo\Producto;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Collection;

/**
 * Único lugar donde se calcula un precio. Lo usan catálogo, carrito, pedido,
 * PDF y lealtad, así que todos dan el mismo total.
 *
 * Reglas confirmadas:
 * - 1 a 3: tres tipos de promoción; si hay varias vigentes gana la de mayor
 *   jerarquía, y dentro de ella el escalón de volumen más alto que alcance.
 * - Si el cliente tiene lista de precios con ese producto, se usa ese precio
 *   en vez del de su sucursal.
 * - 4: los cálculos parten del precio con IVA. Configuraciones dice si el
 *   precio cargado ya lo incluye o hay que sumar la tasa del producto.
 */
final class MotorPrecios
{
    public function __construct(private readonly Config $config, private readonly ListasDePrecios $listas) {}

    /**
     * @param  Collection<int, Promocion>  $vigentes  Promociones vigentes del producto en la sucursal.
     */
    public function cotizar(Producto $producto, Precio $precio, int $cantidad, Collection $vigentes): Cotizacion
    {
        $tasa = (float) $producto->iva_tasa;
        $lista = $this->listas->precio($producto) ?? (float) $precio->precio;
        $conIva = $this->incluyenIva() ? $lista : $lista * (1 + $tasa / 100);
        $sinIva = $conIva / (1 + $tasa / 100);

        $promocion = $this->elegir($vigentes, $cantidad);
        $bruto = $conIva * $cantidad;
        $neto = $promocion === null ? $bruto : $this->aplicar($promocion, $conIva, $cantidad);

        $total = round($neto, 2);
        $iva = round($total - $total / (1 + $tasa / 100), 2);

        return new Cotizacion(
            precioUnitario: round($sinIva, 2),
            precioUnitarioConIva: round($conIva, 2),
            ivaTasa: $tasa,
            cantidad: $cantidad,
            subtotal: round($total - $iva, 2),
            descuento: round($bruto - $total, 2),
            iva: $iva,
            total: $total,
            promocion: $promocion,
            etiqueta: $promocion === null ? null : $this->etiqueta($promocion),
        );
    }

    /**
     * La promoción que se anuncia en el catálogo: la de mayor jerarquía y, si
     * es de volumen, su primer escalón.
     *
     * @param  Collection<int, Promocion>  $vigentes
     */
    public function promocionAnunciada(Collection $vigentes): ?Promocion
    {
        $jerarquia = $this->deMayorJerarquia($vigentes);

        return $jerarquia->sortBy('cantidad_minima')->first();
    }

    public function etiqueta(Promocion $promocion): string
    {
        $descuento = rtrim(rtrim(number_format((float) $promocion->descuento, 2, '.', ''), '0'), '.');

        return match ($promocion->tipo) {
            TipoPromocion::Normal => "{$descuento}% de Descuento",
            TipoPromocion::Volumen => "Por {$promocion->cantidad_minima} Piezas {$descuento}% de Descuento",
            TipoPromocion::AxB => "Si compra {$promocion->piezas_lleva} solo paga {$promocion->piezas_paga}",
        };
    }

    public function incluyenIva(): bool
    {
        return (bool) $this->config->get('farmadev.precios.incluyen_iva', true);
    }

    /**
     * @param  Collection<int, Promocion>  $vigentes
     */
    private function elegir(Collection $vigentes, int $cantidad): ?Promocion
    {
        $jerarquia = $this->deMayorJerarquia($vigentes);

        return $jerarquia
            ->filter(fn (Promocion $p) => $p->tipo !== TipoPromocion::Volumen || $p->cantidad_minima <= $cantidad)
            ->filter(fn (Promocion $p) => $p->tipo !== TipoPromocion::AxB || ($p->piezas_lleva ?? 0) <= $cantidad)
            ->sortByDesc('cantidad_minima')
            ->first();
    }

    /**
     * @param  Collection<int, Promocion>  $vigentes
     * @return Collection<int, Promocion>
     */
    private function deMayorJerarquia(Collection $vigentes): Collection
    {
        $utiles = $vigentes->filter(fn (Promocion $p) => $this->esUtil($p));

        if ($utiles->isEmpty()) {
            return $utiles;
        }

        $maxima = $utiles->max('jerarquia');

        return $utiles->where('jerarquia', $maxima)->values();
    }

    private function esUtil(Promocion $promocion): bool
    {
        return match ($promocion->tipo) {
            TipoPromocion::Normal => (float) $promocion->descuento > 0,
            TipoPromocion::Volumen => (float) $promocion->descuento > 0 && $promocion->cantidad_minima > 0,
            TipoPromocion::AxB => ($promocion->piezas_lleva ?? 0) > ($promocion->piezas_paga ?? 0)
                && ($promocion->piezas_paga ?? 0) > 0,
        };
    }

    private function aplicar(Promocion $promocion, float $precio, int $cantidad): float
    {
        $factor = 1 - (float) $promocion->descuento / 100;

        return match ($promocion->tipo) {
            TipoPromocion::Normal => $precio * $cantidad * $factor,
            TipoPromocion::Volumen => (function () use ($promocion, $precio, $cantidad, $factor) {
                $tamano = max(1, $promocion->cantidad_minima);
                $enGrupos = intdiv($cantidad, $tamano) * $tamano;

                return $enGrupos * $precio * $factor + ($cantidad - $enGrupos) * $precio;
            })(),
            TipoPromocion::AxB => (function () use ($promocion, $precio, $cantidad) {
                $lleva = (int) $promocion->piezas_lleva;
                $paga = (int) $promocion->piezas_paga;
                $grupos = intdiv($cantidad, $lleva);

                return ($grupos * $paga + $cantidad % $lleva) * $precio;
            })(),
        };
    }
}
