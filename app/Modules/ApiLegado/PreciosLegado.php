<?php

namespace App\Modules\ApiLegado;

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Cotizacion;
use App\Modules\Precios\MotorPrecios;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;

/**
 * Traduce el motor de precios al formato de "data_suc" del backend anterior:
 * precios sin IVA, el precio ya con el descuento anunciado y la promoción
 * con sus nombres de campo de antes.
 */
final class PreciosLegado
{
    public function __construct(private readonly MotorPrecios $motor) {}

    public function promocion(Producto $producto): ?Promocion
    {
        return $this->motor->promocionAnunciada($producto->promociones);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function datosSucursal(Producto $producto): ?array
    {
        $precio = $producto->precioEnSucursal;

        if (! $precio instanceof Precio || $precio->precio === null) {
            return null;
        }

        $tasa = (float) $producto->iva_tasa;
        $lista = $this->motor->cotizar($producto, $precio, 1, collect())->precioUnitario;
        $promocion = $this->promocion($producto);
        $actual = $promocion === null ? $lista : $this->conDescuento($lista, $promocion);

        $datos = [
            'id' => $precio->id,
            'product_id' => $precio->producto_id,
            'sucursal_id' => $precio->sucursal_id,
            'price' => $actual,
            'cant' => $precio->existencia,
            'created_at' => $precio->created_at,
            'updated_at' => $precio->updated_at,
            'iva_amount' => $this->iva($actual, $tasa),
            'iva_percentage' => $tasa,
        ];

        if ($promocion !== null) {
            $datos['promocion'] = $this->promocionLegado($promocion, $lista, $tasa);
        }

        return $datos;
    }

    /**
     * Cotización de una cantidad con el motor (con IVA).
     */
    public function cotizar(Producto $producto, int $cantidad): ?Cotizacion
    {
        $precio = $producto->precioEnSucursal;

        if (! $precio instanceof Precio || $precio->precio === null) {
            return null;
        }

        return $this->motor->cotizar($producto, $precio, $cantidad, $producto->promociones);
    }

    /**
     * Tipo como lo nombraba el backend anterior.
     */
    public static function tipo(TipoPromocion $tipo): string
    {
        return match ($tipo) {
            TipoPromocion::Normal => 'normal',
            TipoPromocion::Volumen => 'volume',
            TipoPromocion::AxB => 'axb',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function promocionLegado(Promocion $promocion, float $lista, float $tasa): array
    {
        $porcentaje = (int) round((float) $promocion->descuento);

        return [
            'name' => $promocion->nombre,
            'description' => $promocion->descripcion,
            'min_buy' => $promocion->cantidad_minima ?: 1,
            'discount' => $this->motor->etiqueta($promocion),
            'start_date' => $promocion->inicia_el->toDateString(),
            'end_date' => $promocion->termina_el->toDateString(),
            'old_price' => $lista,
            'old_price_iva' => $this->iva($lista, $tasa),
            'hierarchy' => $promocion->jerarquia,
            'type' => self::tipo($promocion->tipo),
            'percent' => $porcentaje,
            'min_quantity' => $promocion->tipo === TipoPromocion::Volumen ? $promocion->cantidad_minima : null,
            'total_pieces' => $promocion->piezas_lleva,
            'pieces_to_pay' => $promocion->piezas_paga,
        ];
    }

    /**
     * Como antes: las promociones normal y de volumen se anuncian con el
     * precio ya descontado; la AxB no cambia el precio unitario.
     */
    private function conDescuento(float $lista, Promocion $promocion): float
    {
        if ($promocion->tipo === TipoPromocion::AxB) {
            return $lista;
        }

        return round($lista * (1 - (float) $promocion->descuento / 100), 2);
    }

    private function iva(float $importe, float $tasa): float
    {
        return round($importe * $tasa / 100, 2);
    }
}
