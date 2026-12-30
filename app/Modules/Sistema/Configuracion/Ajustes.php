<?php

namespace App\Modules\Sistema\Configuracion;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Valores editables desde la pantalla de Configuraciones.
 *
 * Cada clave apunta a una entrada de config(): si el administrador la cambió
 * en el panel, ese valor gana; si no, queda el del .env. Las credenciales
 * (bases de datos, correo) no están aquí a propósito: se cargan por variables
 * de entorno. Las de pago tienen su pantalla y se guardan cifradas (ver
 * App\Modules\Pagos\Configuracion\CredencialesDePasarelas).
 */
final class Ajustes
{
    private const CACHE = 'farmadev.ajustes';

    /**
     * Clave del ajuste => entrada de config() que sobrescribe.
     */
    public const CLAVES = [
        'marca_nombre' => 'farmadev.marca.nombre',
        'marca_correo_contacto' => 'farmadev.marca.correo_contacto',
        'marca_telefono' => 'farmadev.marca.telefono',
        'marca_whatsapp' => 'farmadev.marca.whatsapp',
        'marca_direccion' => 'farmadev.marca.direccion',
        'marca_logo' => 'farmadev.marca.logo',
        'marca_colores' => 'farmadev.marca.colores',
        'zona_horaria' => 'app.timezone',
        'correo_remitente_direccion' => 'mail.from.address',
        'correo_remitente_nombre' => 'mail.from.name',
        'modulos' => 'farmadev.modulos',
        'precios_incluyen_iva' => 'farmadev.precios.incluyen_iva',
        'pedido_monto_minimo' => 'farmadev.pedidos.monto_minimo',
        'api_legado_variante' => 'farmadev.api_legado.variante',
    ];

    public function __construct(
        private readonly Cache $cache,
        private readonly Config $config,
    ) {}

    /**
     * Aplica sobre config() lo guardado en el panel. Si la tabla aún no
     * existe (instalación nueva, antes de migrar) no hace nada.
     */
    public function aplicar(): void
    {
        try {
            $guardados = $this->guardados();
        } catch (Throwable) {
            return;
        }

        foreach ($guardados as $clave => $valor) {
            if (isset(self::CLAVES[$clave])) {
                $this->config->set(self::CLAVES[$clave], $valor);
            }
        }

        $this->config->set('app.name', $this->config->get('farmadev.marca.nombre'));

        $zona = $this->config->get('app.timezone');

        if (is_string($zona) && $zona !== '') {
            date_default_timezone_set($zona);
        }
    }

    /**
     * Valores vigentes de todas las claves (panel o .env).
     *
     * @return array<string, mixed>
     */
    public function vigentes(): array
    {
        $valores = [];

        foreach (self::CLAVES as $clave => $entrada) {
            $valores[$clave] = $this->config->get($entrada);
        }

        return $valores;
    }

    /**
     * @param  array<string, mixed>  $valores
     */
    public function guardar(array $valores): void
    {
        DB::transaction(function () use ($valores) {
            foreach ($valores as $clave => $valor) {
                if (! isset(self::CLAVES[$clave])) {
                    continue;
                }

                Ajuste::query()->updateOrCreate(['clave' => $clave], ['valor' => $valor]);
            }
        });

        $this->cache->forget(self::CACHE);
        $this->aplicar();
    }

    /**
     * @return array<string, mixed>
     */
    private function guardados(): array
    {
        /** @var array<string, mixed> */
        return $this->cache->rememberForever(
            self::CACHE,
            fn () => Ajuste::query()->pluck('valor', 'clave')->all(),
        );
    }
}
