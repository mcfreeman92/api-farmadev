<?php

namespace App\Modules\Inventario;

enum TipoMovimiento: string
{
    case Entrada = 'entrada';
    case Salida = 'salida';
    case Ajuste = 'ajuste';
    case Sincronizacion = 'sincronizacion';

    public function nombre(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Salida => 'Salida',
            self::Ajuste => 'Ajuste',
            self::Sincronizacion => 'Sincronización',
        };
    }
}
