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

    public static function esFijo(string $nombre): bool
    {
        return self::tryFrom($nombre) !== null;
    }
}
