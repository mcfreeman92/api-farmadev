<?php

namespace App\Modules\Pagos;

use RuntimeException;

/**
 * La pasarela rechazó la operación o no respondió. El mensaje es apto para
 * el cliente; el detalle técnico va al log.
 */
final class ErrorDePasarela extends RuntimeException
{
    public function __construct(string $mensaje, public readonly ?string $codigo = null)
    {
        parent::__construct($mensaje);
    }
}
