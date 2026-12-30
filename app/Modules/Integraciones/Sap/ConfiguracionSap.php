<?php

namespace App\Modules\Integraciones\Sap;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Lo que se guarda en Integraciones > SAP. Al arrancar se pone en
 * config('services.sap'), de donde lo lee el cliente. En la base y en la
 * caché la conexión siempre va cifrada.
 */
final class ConfiguracionSap
{
    public const CAMPOS = ['url', 'base_datos', 'usuario', 'contrasena', 'ca'];

    private const CACHE = 'farmadev.sap';

    public function __construct(private readonly Cache $cache, private readonly Config $config) {}

    /**
     * Si la tabla aún no existe (instalación nueva, antes de migrar) no hace nada.
     */
    public function aplicar(): void
    {
        try {
            $fila = $this->fila();
        } catch (Throwable) {
            return;
        }

        $datos = $this->descifrar($fila['conexion']) ?? [];

        foreach (self::CAMPOS as $campo) {
            $this->config->set("services.sap.{$campo}", $datos[$campo] ?? null);
        }

        $this->config->set('services.sap.cada_minutos', $fila['cada_minutos']);
    }

    /**
     * Incluye la contraseña: no se manda al navegador.
     *
     * @return array<string, string>
     */
    public function conexion(): array
    {
        return $this->descifrar($this->fila()['conexion']) ?? [];
    }

    /**
     * Hay conexión guardada, pero se cifró con otra APP_KEY.
     */
    public function ilegible(): bool
    {
        return $this->descifrar($this->fila()['conexion']) === null;
    }

    public function mapeo(): Mapeo
    {
        return Mapeo::desde($this->fila()['mapeo']);
    }

    public function cadaMinutos(): int
    {
        return $this->fila()['cada_minutos'];
    }

    /**
     * @param  array<string, string>  $conexion
     */
    public function guardarConexion(array $conexion): void
    {
        // Sin leer la conexión anterior: puede estar cifrada con otra APP_KEY.
        $this->guardar(['conexion' => $conexion === [] ? null : $conexion]);
    }

    public function guardarMapeo(Mapeo $mapeo, int $cadaMinutos): void
    {
        $this->guardar(['mapeo' => $mapeo->aArreglo(), 'cada_minutos' => $cadaMinutos]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function guardar(array $datos): void
    {
        $fila = SapConfiguracion::query()->select('id')->oldest('id')->first() ?? new SapConfiguracion;
        $fila->fill($datos)->save();
        $this->cache->forget(self::CACHE);
        $this->aplicar();
    }

    /**
     * @return array<string, string>|null null si no se puede leer
     */
    private function descifrar(?string $cifrada): ?array
    {
        if ($cifrada === null) {
            return [];
        }

        try {
            $datos = json_decode(Crypt::decryptString($cifrada), true);
        } catch (Throwable) {
            return null;
        }

        return is_array($datos) ? array_map(strval(...), array_filter($datos, is_scalar(...))) : null;
    }

    /**
     * @return array{conexion: string|null, mapeo: array<string, mixed>, cada_minutos: int}
     */
    private function fila(): array
    {
        /** @var array{conexion: string|null, mapeo: array<string, mixed>, cada_minutos: int} */
        return $this->cache->rememberForever(self::CACHE, function () {
            $fila = SapConfiguracion::query()->toBase()->oldest('id')->first();
            $mapeo = json_decode((string) ($fila->mapeo ?? ''), true);

            return [
                'conexion' => isset($fila->conexion) ? (string) $fila->conexion : null,
                'mapeo' => is_array($mapeo) ? $mapeo : [],
                'cada_minutos' => (int) ($fila->cada_minutos ?? 0),
            ];
        });
    }
}
