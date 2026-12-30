<?php

namespace App\Modules\Pagos\Configuracion;

use App\Modules\Pagos\Pasarela;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Credenciales de las formas de pago guardadas en el panel.
 *
 * Al arrancar se ponen en config(), de donde las leen los clientes de cada
 * pasarela. En la base y en la caché siempre van cifradas.
 */
final class CredencialesDePasarelas
{
    private const CACHE = 'farmadev.pasarelas';

    public function __construct(
        private readonly Cache $cache,
        private readonly Config $config,
    ) {}

    /**
     * Si la tabla aún no existe (instalación nueva, antes de migrar) no hace nada.
     */
    public function aplicar(): void
    {
        try {
            $filas = $this->filas();
        } catch (Throwable) {
            return;
        }

        $activas = [];

        foreach (Pasarela::cases() as $pasarela) {
            $fila = $filas[$pasarela->value] ?? null;
            $datos = $this->descifrar($fila['credenciales'] ?? null);

            foreach ($pasarela->campos() as $campo) {
                $this->config->set($pasarela->entrada().'.'.$campo->clave, $datos[$campo->clave] ?? null);
            }

            // Con credenciales que no se pueden leer, la forma de pago no se ofrece.
            if ($fila !== null && $fila['activa'] && $datos !== null) {
                $activas[] = $pasarela->value;
            }
        }

        $this->config->set('farmadev.pasarelas', $activas);
    }

    /**
     * Datos guardados de una pasarela, incluidos los secretos: no se mandan
     * al navegador.
     *
     * @return array<string, string>
     */
    public function de(Pasarela $pasarela): array
    {
        return $this->descifrar($this->filas()[$pasarela->value]['credenciales'] ?? null) ?? [];
    }

    public function encendida(Pasarela $pasarela): bool
    {
        return $this->filas()[$pasarela->value]['activa'] ?? false;
    }

    /**
     * Hay credenciales, pero se cifraron con otra APP_KEY.
     */
    public function ilegible(Pasarela $pasarela): bool
    {
        return $this->descifrar($this->filas()[$pasarela->value]['credenciales'] ?? null) === null;
    }

    /**
     * @param  array<string, string>  $credenciales
     */
    public function guardar(Pasarela $pasarela, bool $activa, array $credenciales): void
    {
        // Sin leer las credenciales anteriores: pueden estar cifradas con otra APP_KEY.
        $fila = ConfiguracionPasarela::query()->select(['id', 'pasarela', 'activa'])->firstOrNew(['pasarela' => $pasarela->value]);
        $fila->activa = $activa;
        $fila->credenciales = $credenciales;
        $fila->save();

        $this->cache->forget(self::CACHE);
        $this->aplicar();
    }

    /**
     * @return array<string, string>|null null si no se pueden leer
     */
    private function descifrar(?string $cifradas): ?array
    {
        if ($cifradas === null) {
            return [];
        }

        try {
            $datos = json_decode(Crypt::decryptString($cifradas), true);
        } catch (Throwable) {
            // Otra APP_KEY, o ninguna todavía.
            return null;
        }

        return is_array($datos) ? array_map(strval(...), array_filter($datos, is_scalar(...))) : null;
    }

    /**
     * @return array<string, array{activa: bool, credenciales: string|null}>
     */
    private function filas(): array
    {
        /** @var array<string, array{activa: bool, credenciales: string|null}> */
        return $this->cache->rememberForever(self::CACHE, fn () => ConfiguracionPasarela::query()->toBase()->get()
            ->mapWithKeys(fn (object $fila) => [(string) $fila->pasarela => [
                'activa' => (bool) $fila->activa,
                'credenciales' => $fila->credenciales === null ? null : (string) $fila->credenciales,
            ]])->all());
    }
}
