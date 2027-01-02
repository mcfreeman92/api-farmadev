<?php

namespace App\Modules\Lealtad\Servicios;

use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\TipoBolsa;

/**
 * La bolsa general, donde caen las compras que no cubre la regla de un
 * laboratorio. Toda instalación tiene una.
 */
final class BolsaGeneral
{
    public function __invoke(): void
    {
        if (Bolsa::query()->where('tipo', TipoBolsa::General)->exists()) {
            return;
        }

        Bolsa::query()->create([
            'tipo' => TipoBolsa::General,
            'nombre' => 'Puntos generales',
            'descripcion' => 'Bolsa general del programa de lealtad.',
            'condiciones' => 'Canjeables solo por recompensas generales.',
        ]);
    }
}
