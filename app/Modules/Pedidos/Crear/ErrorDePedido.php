<?php

namespace App\Modules\Pedidos\Crear;

use RuntimeException;

/**
 * Algo impide crear el pedido. El código es estable para que cada API lo
 * traduzca a su forma de error.
 */
final class ErrorDePedido extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $detalles
     */
    public function __construct(
        public readonly string $codigo,
        string $mensaje,
        public readonly array $detalles = [],
    ) {
        parent::__construct($mensaje);
    }
}
