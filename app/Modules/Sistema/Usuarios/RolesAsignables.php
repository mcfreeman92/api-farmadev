<?php

namespace App\Modules\Sistema\Usuarios;

use App\Models\User;
use App\Modules\Sistema\Acceso\Alcance;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sistema\Acceso\RolFijo;

/**
 * Roles que un usuario puede repartir a usuarios internos.
 *
 * - Cliente, Consultor y Asistente de compra no: cada uno se gestiona en su módulo.
 * - Administrador solo lo da otro Administrador.
 * - Nadie más puede dar un rol con permisos que él no tiene, ni un rol
 *   global si su propio alcance es por sucursal. Así nadie sube de nivel
 *   a otro (ni a sí mismo) desde la pantalla de usuarios.
 */
final class RolesAsignables
{
    /**
     * @return list<string>
     */
    public static function para(User $actor): array
    {
        $roles = Rol::query()
            ->whereNotIn('name', RolFijo::conModuloPropio())
            ->with('permissions')
            ->orderBy('name')
            ->get();

        if ($actor->esAdministrador()) {
            return array_values($roles->map(fn (Rol $rol): string => $rol->name)->all());
        }

        $propios = $actor->getAllPermissions()->pluck('name');
        $global = $actor->tieneAlcanceGlobal();

        return array_values($roles
            ->reject(fn (Rol $rol) => $rol->esAdministrador())
            ->filter(fn (Rol $rol) => $global || $rol->alcance === Alcance::Sucursal)
            ->filter(fn (Rol $rol) => $rol->permissions->pluck('name')->diff($propios)->isEmpty())
            ->map(fn (Rol $rol): string => $rol->name)
            ->all());
    }
}
