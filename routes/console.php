<?php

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

Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('queue:prune-batches --hours=48')->daily();
Schedule::command('activitylog:clean --force')->weekly();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();
