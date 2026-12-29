<?php

namespace App\Modules\Pedidos;

enum TipoComprobante: string
{
    /** Valor por defecto (regla 9). */
    case Factura = 'factura';
    case Ticket = 'ticket';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Factura => 'Factura',
            self::Ticket => 'Ticket',
        };
    }
}
