<?php

namespace App\Modules\Integraciones\Sap;

use App\Modules\Modulo;
use Illuminate\Console\Command;

final class SincronizarSapComando extends Command
{
    protected $signature = 'sap:sincronizar {--ahora : Correr aquí en lugar de mandarlo a la cola}';

    protected $description = 'Trae de SAP Business One artículos, precios y existencias';

    public function handle(SincronizarCatalogo $sincronizar): int
    {
        if (! Modulo::Integraciones->activo() || ! ClienteSap::configurado()) {
            $this->warn('SAP no está configurado o el módulo de integraciones está apagado.');

            return self::SUCCESS;
        }

        if (! $this->option('ahora')) {
            SincronizarConSap::dispatch();
            $this->info('Sincronización enviada a la cola.');

            return self::SUCCESS;
        }

        $cuenta = $sincronizar();
        $this->info("Artículos: {$cuenta['articulos']} (nuevos: {$cuenta['nuevos']}), precios por sucursal: {$cuenta['precios']}.");

        return self::SUCCESS;
    }
}
