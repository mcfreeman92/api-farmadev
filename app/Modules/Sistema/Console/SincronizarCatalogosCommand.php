<?php

namespace App\Modules\Sistema\Console;

use App\Modules\Lealtad\Servicios\BolsaGeneral;
use App\Modules\Pedidos\SincronizarEstados;
use Illuminate\Console\Command;

class SincronizarCatalogosCommand extends Command
{
    protected $signature = 'farmadev:catalogos';

    protected $description = 'Carga los catálogos base, como los estados de pago y envío y la bolsa general de puntos (se corre en cada despliegue)';

    public function handle(SincronizarEstados $estados, BolsaGeneral $bolsa): int
    {
        $estados();
        $bolsa();

        $this->components->info('Catálogos base al día.');

        return self::SUCCESS;
    }
}
