<?php

namespace App\Modules\Integraciones\Sap;

use App\Modules\Modulo;
use Illuminate\Console\Command;

final class SincronizarSapComando extends Command
{
    protected $signature = 'sap:sincronizar {--ahora : Correr aquí en lugar de mandarlo a la cola}';

    protected $description = 'Trae de SAP Business One artículos, precios y existencias';

    public function handle(ImportarDeSap $importar): int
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

        try {
            $importacion = $importar();
        } catch (ErrorDeSap $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $cuenta = $importacion->cuenta ?? [];
        $this->info(sprintf(
            'Artículos: %d (nuevos: %d), precios por sucursal: %d.',
            $cuenta['articulos'] ?? 0, $cuenta['nuevos'] ?? 0, $cuenta['precios'] ?? 0,
        ));

        if ($importacion->mensaje !== null) {
            $this->warn($importacion->mensaje);
        }

        return self::SUCCESS;
    }
}
