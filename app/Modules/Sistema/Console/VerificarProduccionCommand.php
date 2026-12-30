<?php

namespace App\Modules\Sistema\Console;

use App\Modules\Integraciones\Sap\ConfiguracionSap;
use App\Modules\Pagos\Configuracion\CredencialesDePasarelas;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\PasarelasActivas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Revisa que una instalación esté lista para recibir clientes reales.
 * Solo lee la configuración; no cambia nada ni muestra valores secretos.
 */
final class VerificarProduccionCommand extends Command
{
    public const LATIDO = 'farmadev:latido-scheduler';

    protected $signature = 'farmadev:verificar';

    protected $description = 'Revisa que la instalación esté lista para producción (sin mostrar secretos)';

    /** @var list<array{string, string, string}> */
    private array $filas = [];

    private int $fallas = 0;

    public function handle(): int
    {
        $this->revisar('Entorno de producción', app()->environment('production'), 'APP_ENV debe ser production');
        $this->revisar('Modo depuración apagado', ! config('app.debug'), 'APP_DEBUG debe ser false');
        $this->revisar('Llave de la aplicación', filled(config('app.key')), 'falta APP_KEY (php artisan key:generate)');
        $this->revisar('URL con https', str_starts_with((string) config('app.url'), 'https://'), 'APP_URL debe empezar con https://');
        $this->revisar('Zona horaria de México', config('app.timezone') === 'America/Mexico_City', 'APP_TIMEZONE debe ser America/Mexico_City');
        $this->revisar('Base de datos', $this->conecta(), 'no se pudo conectar con la base de datos');
        $this->revisar('Migraciones al día', $this->migracionesAlDia(), 'faltan migraciones (php artisan migrate --force)');
        $this->revisar('Cola fuera de sync', config('queue.default') !== 'sync', 'QUEUE_CONNECTION no debe ser sync (correos y avisos tardarían la respuesta)');
        $this->revisar('Scheduler corriendo', Cache::has(self::LATIDO), 'no hay latido del scheduler en los últimos 5 minutos (cron de schedule:run)', aviso: true);
        $this->revisar('Correo configurado', ! in_array(config('mail.default'), ['log', 'array'], true), 'MAIL_MAILER sigue en log o array');
        $this->revisar('Almacenamiento escribible', $this->escribible(), 'storage/app no se puede escribir');

        foreach (PasarelasActivas::todas() as $pasarela) {
            $faltan = $this->faltanLlaves($pasarela);
            $this->revisar("Pasarela {$pasarela->value}", $faltan === [], 'en el panel, Pagos: falta '.implode(', ', $faltan));
        }

        foreach (Pasarela::cases() as $pasarela) {
            if ($this->ilegible($pasarela)) {
                $this->revisar("Credenciales de {$pasarela->value}", false, 'se guardaron con otra APP_KEY; vuelve a cargarlas en Pagos');
            }
        }

        if ($this->sapIlegible()) {
            $this->revisar('Conexión con SAP', false, 'se guardó con otra APP_KEY; vuelve a cargarla en Importar de SAP');
        }

        $this->table(['Revisión', 'Estado', 'Qué hacer'], $this->filas);

        if ($this->fallas > 0) {
            $this->components->error("{$this->fallas} revisiones fallaron.");

            return self::FAILURE;
        }

        $this->components->info('La instalación está lista.');

        return self::SUCCESS;
    }

    private function revisar(string $nombre, bool $bien, string $remedio, bool $aviso = false): void
    {
        if (! $bien && ! $aviso) {
            $this->fallas++;
        }

        $this->filas[] = [$nombre, $bien ? 'bien' : ($aviso ? 'aviso' : 'falla'), $bien ? '' : $remedio];
    }

    private function conecta(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function migracionesAlDia(): bool
    {
        try {
            $hechas = DB::table('migrations')->pluck('migration')->all();
        } catch (Throwable) {
            return false;
        }

        $archivos = array_map(fn (string $f) => basename($f, '.php'), glob(database_path('migrations/*.php')) ?: []);

        return array_diff($archivos, $hechas) === [];
    }

    private function escribible(): bool
    {
        try {
            Storage::disk('local')->put('.verificar', 'ok');
            Storage::disk('local')->delete('.verificar');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function ilegible(Pasarela $pasarela): bool
    {
        try {
            return app(CredencialesDePasarelas::class)->ilegible($pasarela);
        } catch (Throwable) {
            return false;
        }
    }

    private function sapIlegible(): bool
    {
        try {
            return app(ConfiguracionSap::class)->ilegible();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<string>
     */
    private function faltanLlaves(Pasarela $pasarela): array
    {
        $faltan = [];

        foreach ($pasarela->campos() as $campo) {
            if (($campo->obligatorio || $campo->paraAvisos) && blank(config($pasarela->entrada().'.'.$campo->clave))) {
                $faltan[] = $campo->etiqueta;
            }

            if ($campo->clave === 'modo' && config($pasarela->entrada().'.modo') !== 'live') {
                $faltan[] = 'pasar a modo Producción';
            }
        }

        return $faltan;
    }
}
