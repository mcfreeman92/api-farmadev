<?php

namespace App\Modules\Pedidos\Reglas;

use Carbon\CarbonImmutable;

enum Periodo: string
{
    case Pedido = 'pedido';
    case Dia = 'dia';
    case Semana = 'semana';
    case Mes = 'mes';
    case Anio = 'anio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pedido => 'por pedido',
            self::Dia => 'al día',
            self::Semana => 'a la semana',
            self::Mes => 'al mes',
            self::Anio => 'al año',
        };
    }

    /**
     * Inicio del periodo en curso, con la hora de la instalación. La semana
     * empieza el lunes. Un pedido no mira compras anteriores.
     */
    public function desde(): ?CarbonImmutable
    {
        $ahora = CarbonImmutable::now();

        return match ($this) {
            self::Pedido => null,
            self::Dia => $ahora->startOfDay(),
            self::Semana => $ahora->startOfWeek(CarbonImmutable::MONDAY),
            self::Mes => $ahora->startOfMonth(),
            self::Anio => $ahora->startOfYear(),
        };
    }
}
