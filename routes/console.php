<?php

use App\Modules\Integraciones\Sap\ClienteSap;
use App\Modules\Integraciones\Sap\SincronizarConSap;
use App\Modules\Sistema\Console\VerificarProduccionCommand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Tareas programadas
|--------------------------------------------------------------------------
|
| El servidor solo necesita una línea en cron:
| * * * * * cd /ruta/a/farmadev && php artisan schedule:run >> /dev/null 2>&1
|
| Ninguna tarea de mantenimiento se expone como ruta pública.
|
*/

// Latido para que farmadev:verificar sepa que el cron del scheduler corre.
Schedule::call(fn () => Cache::put(VerificarProduccionCommand::LATIDO, now()->toIso8601String(), now()->addMinutes(5)))->everyMinute()->name('latido');
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('queue:prune-batches --hours=48')->daily();
Schedule::command('activitylog:clean --force')->weekly();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();
Schedule::command('lealtad:vencer')->dailyAt('00:15')->timezone(config('app.timezone'))->withoutOverlapping();

// SAP Business One: solo si hay conexión y un intervalo guardados en Integraciones > SAP.
$minutosSap = (int) config('services.sap.cada_minutos');

if (ClienteSap::configurado() && $minutosSap > 0) {
    Schedule::job(new SincronizarConSap)->name('sap')->withoutOverlapping()->cron(match (true) {
        $minutosSap < 60 => "*/{$minutosSap} * * * *",
        $minutosSap < 1440 => '0 */'.intdiv($minutosSap, 60).' * * *',
        default => '0 3 * * *',
    });
}
