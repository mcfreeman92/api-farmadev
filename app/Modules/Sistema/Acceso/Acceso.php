<?php

namespace App\Modules\Sistema\Acceso;

/**
 * Permisos de entrada. Un rol puede tener uno, otro o ambos.
 */
final class Acceso
{
    public const PANEL = 'acceso.panel';

    public const ECOMMERCE = 'acceso.ecommerce';

    /** Comprar en el ecommerce a nombre de un cliente de su sucursal (vendedor). */
    public const OPERAR_COMO_CLIENTE = 'acceso.operar_como_cliente';

    /**
     * @return list<string>
     */
    public static function todos(): array
    {
        return [self::PANEL, self::ECOMMERCE, self::OPERAR_COMO_CLIENTE];
    }
}
