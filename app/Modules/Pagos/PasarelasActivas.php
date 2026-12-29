<?php

namespace App\Modules\Pagos;

/**
 * Qué pasarelas ofrece esta instalación (Configuraciones o FARMADEV_PASARELAS).
 */
final class PasarelasActivas
{
    public static function incluye(Pasarela $pasarela): bool
    {
        $activas = config('farmadev.pasarelas');

        return is_array($activas) && in_array($pasarela->value, $activas, true);
    }

    /**
     * @return list<Pasarela>
     */
    public static function todas(): array
    {
        return array_values(array_filter(Pasarela::cases(), self::incluye(...)));
    }

    /**
     * Reconoce los nombres que mandan los fronts anteriores en tipo_pago.
     */
    public static function desdeTexto(?string $texto): ?Pasarela
    {
        $texto = mb_strtolower(trim((string) $texto));

        return match (true) {
            str_contains($texto, 'paypal') => Pasarela::PayPal,
            str_contains($texto, 'openpay'), str_contains($texto, 'tarjeta') => Pasarela::OpenPay,
            str_contains($texto, 'transfer'), str_contains($texto, 'spei') => Pasarela::Transferencia,
            default => null,
        };
    }
}
