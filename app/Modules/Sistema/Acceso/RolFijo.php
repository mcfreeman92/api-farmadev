<?php

namespace App\Modules\Sistema\Acceso;

/**
 * Roles que se crean al instalar y no se pueden borrar, renombrar ni
 * cambiar desde el panel. "Cliente" conserva el nombre exacto porque los
 * fronts actuales lo buscan así en roles o role.
 */
enum RolFijo: string
{
    case Cliente = 'Cliente';
    case Administrador = 'Administrador';
    /** Solo entra a la tienda, y nunca hace un pedido. */
    case Consultor = 'Consultor';
    /** Entra a un panel limitado y a la tienda a nombre de sus clientes. Los fronts lo conocen como "Vendedor". */
    case AsistenteDeCompra = 'Asistente de compra';

    public static function esFijo(string $nombre): bool
    {
        return self::tryFrom($nombre) !== null;
    }

    /**
     * Roles cuyas cuentas se gestionan en su propio módulo del panel y no
     * en Usuarios, donde tampoco se pueden repartir.
     *
     * @return list<string>
     */
    public static function conModuloPropio(): array
    {
        return [self::Cliente->value, self::Consultor->value, self::AsistenteDeCompra->value];
    }
}
