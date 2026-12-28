<?php

namespace App\Modules\Lealtad;

enum EstadoMovimiento: string
{
    /** Nace con el pedido; se acredita cuando el pedido se paga. */
    case Pendiente = 'pendiente';
    case Acreditado = 'acreditado';
    case Aplicado = 'aplicado';
    case Cancelado = 'cancelado';
}
