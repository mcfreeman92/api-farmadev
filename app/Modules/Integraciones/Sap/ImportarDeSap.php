<?php

namespace App\Modules\Integraciones\Sap;

use App\Modules\Integraciones\EstadoImportacion;
use App\Modules\Integraciones\Importacion;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Una importación completa: catálogo y, si se pidió, promociones. Deja su
 * renglón en el historial, también cuando falla.
 */
final class ImportarDeSap
{
    public const CANDADO = 'farmadev.importar-sap';

    public function __construct(
        private readonly ClienteSap $sap,
        private readonly SincronizarCatalogo $catalogo,
        private readonly SincronizarPromociones $promociones,
        private readonly ConfiguracionSap $configuracion,
    ) {}

    /**
     * @throws Throwable
     */
    public function __invoke(?int $quien = null): Importacion
    {
        $candado = Cache::lock(self::CANDADO, 3600);

        if (! $candado->get()) {
            throw new ErrorDeSap('Ya hay una importación de SAP corriendo.');
        }

        // Con el candado en la mano, una que siga "corriendo" se quedó a medias.
        Importacion::query()->where('origen', 'sap')->where('estado', EstadoImportacion::Corriendo)
            ->update(['estado' => EstadoImportacion::Fallida, 'mensaje' => 'Se interrumpió antes de terminar.', 'termino_en' => now()]);

        $importacion = Importacion::query()->create(['origen' => 'sap', 'estado' => EstadoImportacion::Corriendo, 'user_id' => $quien]);

        try {
            $mapeo = $this->configuracion->mapeo();
            $resultado = ($this->catalogo)($mapeo, function (array $cuenta) use ($importacion): void {
                $importacion->update(['cuenta' => $cuenta]);
            });
            $cuenta = $resultado['cuenta'];
            $importacion->update(['cuenta' => $cuenta, 'errores' => $resultado['errores']]);

            if ($mapeo->promociones) {
                $cuenta['promociones'] = ($this->promociones)();
            }

            $importacion->update([
                'estado' => $resultado['fallidos'] > 0 ? EstadoImportacion::ConErrores : EstadoImportacion::Terminada,
                'cuenta' => $cuenta,
                'mensaje' => $resultado['fallidos'] > 0 ? "{$resultado['fallidos']} artículos no entraron." : null,
                'termino_en' => now(),
            ]);

            activity('integraciones')->withProperties($cuenta)->log('Sincronización con SAP');
        } catch (Throwable $error) {
            $importacion->update([
                'estado' => EstadoImportacion::Fallida,
                'mensaje' => $error instanceof ErrorDeSap ? $error->getMessage() : 'Error inesperado; el detalle está en el log.',
                'termino_en' => now(),
            ]);

            throw $error;
        } finally {
            $this->sap->cerrar();
            $candado->release();
        }

        return $importacion;
    }
}
