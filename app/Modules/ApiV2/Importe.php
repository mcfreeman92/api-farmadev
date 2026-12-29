<?php

namespace App\Modules\ApiV2;

/**
 * Importes como cadena con dos decimales ("116.00") para no perder centavos.
 */
final class Importe
{
    public static function de(float|int|string|null $valor): string
    {
        return number_format((float) $valor, 2, '.', '');
    }

    /**
     * @param  array<string, float|int|string>  $totales
     * @return array<string, string>
     */
    public static function totales(array $totales): array
    {
        return array_map(self::de(...), $totales);
    }
}
