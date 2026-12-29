<?php

namespace App\Modules\Pedidos;

enum TipoComprobante: string
{
    /** Valor por defecto (regla 9). */
    case Factura = 'factura';
    case Ticket = 'ticket';
}
