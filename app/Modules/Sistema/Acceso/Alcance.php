<?php

namespace App\Modules\Sistema\Acceso;

enum Alcance: string
{
    /** Ve y gestiona todas las sucursales. */
    case Global = 'global';

    /** Solo ve y gestiona la sucursal del usuario. */
    case Sucursal = 'sucursal';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Global => 'Todas las sucursales',
            self::Sucursal => 'Solo su sucursal',
        };
    }
}
