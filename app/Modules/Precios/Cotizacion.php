<?php

namespace App\Modules\Precios;

/**
 * Resultado del motor de precios para un producto y una cantidad. Todos los
 * importes van redondeados a centavos.
 */
final readonly class Cotizacion
{
    public function __construct(
        /** Precio unitario de lista sin IVA. */
        public float $precioUnitario,
        /** Precio unitario de lista con IVA. */
        public float $precioUnitarioConIva,
        public float $ivaTasa,
        public int $cantidad,
        /** Importe sin IVA ya con descuento. */
        public float $subtotal,
        /** Ahorro con IVA frente al precio de lista. */
        public float $descuento,
        public float $iva,
        /** Importe con IVA ya con descuento. */
        public float $total,
        public ?Promocion $promocion,
        public ?string $etiqueta,
    ) {}

    public function tienePromocion(): bool
    {
        return $this->promocion !== null;
    }
}
