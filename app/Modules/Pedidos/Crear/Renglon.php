<?php

namespace App\Modules\Pedidos\Crear;

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Cotizacion;

/**
 * Un producto ya revisado y cotizado, listo para guardarse como línea.
 */
final readonly class Renglon
{
    public function __construct(
        public Producto $producto,
        public Cotizacion $cotizacion,
    ) {}
}
