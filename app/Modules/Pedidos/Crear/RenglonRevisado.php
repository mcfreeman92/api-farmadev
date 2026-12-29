<?php

namespace App\Modules\Pedidos\Crear;

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Cotizacion;

/**
 * Un producto de la solicitud con su cotización (si tiene precio) y lo que
 * impide comprarlo, si algo lo impide.
 */
final readonly class RenglonRevisado
{
    public function __construct(
        public Producto $producto,
        public int $cantidad,
        public ?Cotizacion $cotizacion,
        public ?ErrorDePedido $problema = null,
    ) {}
}
