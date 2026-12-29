<?php

namespace App\Modules\Lealtad;

enum EstadoCanje: string
{
    case Solicitado = 'solicitado';
    case Aprobado = 'aprobado';
    case EnPreparacion = 'en_preparacion';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';
    case Rechazado = 'rechazado';

    /** El canje sigue abierto y tiene puntos apartados. */
    public function abierto(): bool
    {
        return in_array($this, [self::Solicitado, self::Aprobado, self::EnPreparacion], true);
    }
}
