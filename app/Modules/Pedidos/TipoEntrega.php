<?php

namespace App\Modules\Pedidos;

enum TipoEntrega: string
{
    /** El cliente recoge en su sucursal (valor por defecto, regla 9). */
    case Recogida = 'recogida';

    /** Se envía a la dirección del cliente. */
    case Envio = 'envio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Recogida => 'Recoger en sucursal',
            self::Envio => 'Envío a domicilio',
        };
    }
}
