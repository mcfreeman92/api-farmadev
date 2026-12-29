<?php

namespace App\Modules\Sistema\Produccion;

/**
 * Compara la forma de dos respuestas JSON: qué rutas de llaves existen y de
 * qué tipo es cada valor. No compara los valores, porque los datos de dos
 * sistemas en paralelo nunca son idénticos.
 */
final class CompararEstructura
{
    /**
     * @return array{faltan: list<string>, sobran: list<string>, tipos: list<string>}
     */
    public function comparar(mixed $vieja, mixed $nueva): array
    {
        $a = $this->forma($vieja);
        $b = $this->forma($nueva);

        $tipos = [];

        foreach (array_intersect_key($a, $b) as $ruta => $tipo) {
            if ($tipo !== $b[$ruta] && $tipo !== 'null' && $b[$ruta] !== 'null') {
                $tipos[] = "{$ruta}: {$tipo} → {$b[$ruta]}";
            }
        }

        return [
            'faltan' => array_keys(array_diff_key($a, $b)),
            'sobran' => array_keys(array_diff_key($b, $a)),
            'tipos' => $tipos,
        ];
    }

    /**
     * Rutas de llaves con su tipo. Las listas se representan por su primer
     * elemento ("[]").
     *
     * @return array<string, string>
     */
    public function forma(mixed $valor, string $prefijo = '$'): array
    {
        if (is_array($valor) && array_is_list($valor)) {
            $forma = [$prefijo => 'lista'];

            return $valor === [] ? $forma : $forma + $this->forma($valor[0], $prefijo.'[]');
        }

        if (is_array($valor)) {
            $forma = [$prefijo => 'objeto'];

            foreach ($valor as $llave => $hijo) {
                $forma += $this->forma($hijo, $prefijo.'.'.$llave);
            }

            return $forma;
        }

        return [$prefijo => match (true) {
            $valor === null => 'null',
            is_bool($valor) => 'booleano',
            is_int($valor), is_float($valor) => 'número',
            default => 'texto',
        }];
    }
}
