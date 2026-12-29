<?php

namespace App\Modules\Sistema\Console;

use App\Modules\Pedidos\SincronizarEstados;
use Illuminate\Console\Command;

class SincronizarCatalogosCommand extends Command
{
    protected $signature = 'farmadev:catalogos';

    protected $description = 'Carga los catálogos base, como los estados de pago y envío (se corre en cada despliegue)';

    public function handle(SincronizarEstados $estados): int
    {
        $estados();

        $this->components->info('Catálogos base al día.');

        return self::SUCCESS;
    }
}
