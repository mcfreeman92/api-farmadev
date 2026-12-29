<?php

namespace App\Modules\Lealtad\Comandos;

use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Modulo;
use Illuminate\Console\Command;

final class VencerPuntosComando extends Command
{
    protected $signature = 'lealtad:vencer';

    protected $description = 'Vence los puntos de lealtad cuya fecha ya pasó';

    public function handle(Monedero $monedero): int
    {
        if (! Modulo::Lealtad->activo()) {
            $this->info('El módulo de lealtad está apagado.');

            return self::SUCCESS;
        }

        $this->info('Movimientos vencidos: '.$monedero->vencer());

        return self::SUCCESS;
    }
}
