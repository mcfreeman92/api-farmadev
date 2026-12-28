<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

final class Archivos
{
    /**
     * URL pública de un archivo guardado. Acepta direcciones completas tal cual.
     */
    public static function url(?string $ruta, ?string $porDefecto = null): ?string
    {
        if ($ruta === null || $ruta === '') {
            return $porDefecto;
        }

        if (str_starts_with($ruta, 'http://') || str_starts_with($ruta, 'https://')) {
            return $ruta;
        }

        return Storage::disk('public')->url($ruta);
    }
}
