<?php

namespace App\Modules\Sistema\Console;

use App\Modules\Sistema\Produccion\CompararEstructura;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Para la marcha en paralelo: pide las mismas rutas de lectura de la API
 * legado al backend viejo y al nuevo y avisa dónde cambia la forma de la
 * respuesta. Solo hace GET, nunca escribe.
 */
final class CompararApiCommand extends Command
{
    protected $signature = 'farmadev:comparar-api
        {vieja : URL base del backend actual, por ejemplo https://api.cliente.com/api}
        {nueva : URL base del backend nuevo, por ejemplo https://pruebas.cliente.com/api}
        {--rutas= : Rutas separadas por coma; si no, las de lectura más usadas}';

    protected $description = 'Compara la forma de las respuestas de la API legado entre el backend actual y el nuevo';

    /** Rutas de solo lectura que no necesitan ids. */
    public const RUTAS = [
        'sucursales', 'rutas', 'perfil', 'user', 'laboratorios', 'category-product', 'products-latest',
        'product-promociones', 'allproducts/productos-remate', 'allproducts/productos-temporada',
        'slider', 'modal', 'top-promo', 'fake-noti', 'metodos-pago', 'get-configuration-api',
        'cart-user', 'fav-user', 'shipping-address', 'billing-address', 'compra', 'noti', 'noti-unread',
        'lealtad/bolsas', 'lealtad/premios', 'lealtad/movimientos', 'lealtad/canjes',
    ];

    public function handle(CompararEstructura $comparar): int
    {
        $rutas = $this->option('rutas')
            ? array_filter(array_map('trim', explode(',', (string) $this->option('rutas'))))
            : self::RUTAS;

        // Los tokens se leen del entorno para que no queden en el historial de la terminal.
        $tokenViejo = (string) getenv('FARMADEV_COMPARAR_TOKEN_VIEJO');
        $tokenNuevo = (string) getenv('FARMADEV_COMPARAR_TOKEN_NUEVO');

        if ($tokenViejo === '' || $tokenNuevo === '') {
            $this->components->warn('Sin FARMADEV_COMPARAR_TOKEN_VIEJO y FARMADEV_COMPARAR_TOKEN_NUEVO solo se comparan las rutas públicas.');
        }

        $diferentes = 0;
        $filas = [];

        foreach ($rutas as $ruta) {
            $vieja = $this->pedir((string) $this->argument('vieja'), $ruta, $tokenViejo);
            $nueva = $this->pedir((string) $this->argument('nueva'), $ruta, $tokenNuevo);

            if ($vieja['estado'] !== $nueva['estado']) {
                $filas[] = [$ruta, "HTTP {$vieja['estado']} → {$nueva['estado']}"];
                $diferentes++;

                continue;
            }

            if ($vieja['estado'] >= 400) {
                $filas[] = [$ruta, "HTTP {$vieja['estado']} en los dos"];

                continue;
            }

            $resultado = $comparar->comparar($vieja['json'], $nueva['json']);
            $notas = array_merge(
                array_map(fn (string $r) => 'falta '.$r, $resultado['faltan']),
                array_map(fn (string $r) => 'tipo '.$r, $resultado['tipos']),
            );

            if ($notas !== []) {
                $diferentes++;
            }

            $filas[] = [$ruta, $notas === [] ? 'igual'.($resultado['sobran'] !== [] ? ' (más campos: '.count($resultado['sobran']).')' : '') : implode("\n", array_slice($notas, 0, 15))];
        }

        $this->table(['Ruta', 'Resultado'], $filas);

        if ($diferentes > 0) {
            $this->components->error("{$diferentes} rutas con diferencias que un front actual podría notar.");

            return self::FAILURE;
        }

        $this->components->info('La forma de las respuestas coincide.');

        return self::SUCCESS;
    }

    /**
     * @return array{estado: int, json: mixed}
     */
    private function pedir(string $base, string $ruta, string $token): array
    {
        try {
            $respuesta = Http::acceptJson()
                ->timeout(20)
                ->when($token !== '', fn ($http) => $http->withToken($token))
                ->get(rtrim($base, '/').'/'.ltrim($ruta, '/'));
        } catch (ConnectionException) {
            return ['estado' => 0, 'json' => null];
        }

        return ['estado' => $respuesta->status(), 'json' => $respuesta->json()];
    }
}
