<?php

namespace App\Modules\Integraciones\Sap;

use App\Modules\Modulo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Trabajo en cola para la sincronización: no bloquea el panel y nunca corre
 * dos veces a la vez.
 */
final class SincronizarConSap implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    public int $uniqueFor = 3600;

    public function __construct(private readonly ?int $quien = null) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(ImportarDeSap $importar): void
    {
        if (Modulo::Integraciones->activo() && ClienteSap::configurado()) {
            $importar($this->quien);
        }
    }
}
