<?php

namespace App\Modules\Sistema\Acceso;

/**
 * Permisos de entrada. Un rol puede tener uno, otro o ambos.
 */
final class Acceso
{
    public const PANEL = 'acceso.panel';

    public const ECOMMERCE = 'acceso.ecommerce';

    /**
     * @return list<string>
     */
    public static function todos(): array
    {
        return [self::PANEL, self::ECOMMERCE];
    }
}
