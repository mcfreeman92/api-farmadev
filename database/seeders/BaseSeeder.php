<?php

namespace Database\Seeders;

use App\Modules\Lealtad\Servicios\BolsaGeneral;
use App\Modules\Pedidos\SincronizarEstados;
use App\Modules\Sistema\Acceso\SincronizarPermisos;
use Illuminate\Database\Seeder;

/**
 * Lo que toda instalación necesita, también en producción: permisos, roles
 * fijos y catálogos base. Lo corren farmadev:instalar y cada despliegue.
 */
class BaseSeeder extends Seeder
{
    public function run(SincronizarPermisos $permisos, SincronizarEstados $estados, BolsaGeneral $bolsa): void
    {
        $permisos();
        $estados();
        $bolsa();
    }
}
