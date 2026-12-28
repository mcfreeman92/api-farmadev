<?php

namespace App\Modules\Sistema\Console;

use App\Modules\Sistema\Acceso\SincronizarPermisos;
use Illuminate\Console\Command;

class SincronizarPermisosCommand extends Command
{
    protected $signature = 'farmadev:permisos';

    protected $description = 'Crea los permisos de los módulos y los roles fijos (se corre en cada despliegue)';

    public function handle(SincronizarPermisos $sincronizar): int
    {
        $sincronizar();

        $this->components->info('Permisos y roles fijos al día.');

        return self::SUCCESS;
    }
}
