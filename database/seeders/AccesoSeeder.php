<?php

namespace Database\Seeders;

use App\Modules\Sistema\Acceso\SincronizarPermisos;
use Illuminate\Database\Seeder;

/**
 * Permisos de los módulos y roles fijos. Es lo único que necesita una
 * instalación en producción (lo corre también farmadev:instalar).
 */
class AccesoSeeder extends Seeder
{
    public function run(SincronizarPermisos $sincronizar): void
    {
        $sincronizar();
    }
}
