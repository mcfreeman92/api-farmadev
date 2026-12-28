<?php

namespace App\Modules\Pedidos\Crear;

/**
 * Resultado de revisar una solicitud: cada renglón con su cotización y todo
 * lo que impide comprar, para mostrarlo de una vez (cotización del checkout).
 */
final readonly class Revision
{
    /**
     * @param  list<RenglonRevisado>  $renglones
     * @param  list<ErrorDePedido>  $problemas  En el orden en que se revisan.
     */
    public function __construct(
        public array $renglones,
        public array $problemas,
        public float $compraMinima,
    ) {}

    public function sePuedeComprar(): bool
    {
        return $this->problemas === [];
    }

    /**
     * @return list<Renglon>
     */
    public function renglonesCotizados(): array
    {
        $cotizados = [];

        foreach ($this->renglones as $renglon) {
            if ($renglon->cotizacion !== null) {
                $cotizados[] = new Renglon($renglon->producto, $renglon->cotizacion);
            }
        }

        return $cotizados;
    }

    /**
     * Totales de los renglones que tienen precio.
     *
     * @return array{subtotal: float, descuento: float, iva: float, total: float}
     */
    public function totales(): array
    {
        $suma = fn (string $campo) => round(array_sum(array_map(
            fn (Renglon $r) => (float) $r->cotizacion->{$campo},
            $this->renglonesCotizados(),
        )), 2);

        return ['subtotal' => $suma('subtotal'), 'descuento' => $suma('descuento'), 'iva' => $suma('iva'), 'total' => $suma('total')];
    }
}
