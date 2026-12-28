<?php

namespace App\Modules\Carrito\Comandos;

use App\Modules\Carrito\VaciarCarritos;
use Illuminate\Console\Command;

final class VaciarCarritosComando extends Command
{
    protected $signature = 'carritos:vaciar {--force : No pedir confirmación}';

    protected $description = 'Vacía los carritos de todos los clientes';

    public function handle(VaciarCarritos $vaciar): int
    {
        if (! $this->option('force') && ! $this->confirm('¿Vaciar los carritos de todos los clientes?')) {
            return self::FAILURE;
        }

        $this->info('Productos quitados: '.$vaciar());

        return self::SUCCESS;
    }
}
