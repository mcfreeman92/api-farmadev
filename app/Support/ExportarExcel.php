<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga de un listado del panel en CSV que Excel abre directo (UTF-8
 * con BOM). Recorre la consulta en bloques para no cargarla entera y
 * neutraliza celdas que Excel tomaría como fórmula.
 */
final class ExportarExcel
{
    /**
     * @template TModel of Model
     *
     * @param  list<string>  $encabezados
     * @param  Builder<TModel>  $consulta
     * @param  Closure(TModel): list<string|int|float|bool|null>  $fila
     */
    public static function descargar(string $nombre, array $encabezados, Builder $consulta, Closure $fila): StreamedResponse
    {
        activity('reportes')->withProperties(['archivo' => $nombre])->log('Exportación de listado');

        return response()->streamDownload(function () use ($encabezados, $consulta, $fila) {
            $salida = fopen('php://output', 'wb');

            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $encabezados, escape: '');

            foreach ($consulta->lazy(500) as $modelo) {
                fputcsv($salida, array_map(self::seguro(...), $fila($modelo)), escape: '');
            }

            fclose($salida);
        }, $nombre.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function seguro(string|int|float|bool|null $valor): string|int|float|null
    {
        if (is_bool($valor)) {
            return $valor ? 'Sí' : 'No';
        }

        return is_string($valor) && preg_match('/^[=+\-@\t\r]/', $valor) === 1 ? "'".$valor : $valor;
    }
}
