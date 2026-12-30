<?php

namespace App\Modules\Integraciones;

enum EstadoImportacion: string
{
    case Corriendo = 'corriendo';
    case Terminada = 'terminada';
    /** Terminó, pero algunos registros no entraron. */
    case ConErrores = 'con_errores';
    case Fallida = 'fallida';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Corriendo => 'Corriendo',
            self::Terminada => 'Terminada',
            self::ConErrores => 'Con errores',
            self::Fallida => 'Falló',
        };
    }
}
