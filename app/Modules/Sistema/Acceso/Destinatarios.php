<?php

namespace App\Modules\Sistema\Acceso;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Usuarios internos a quienes avisar de algo de una sucursal: activos, con
 * el permiso (directo o por rol) y alcance sobre esa sucursal, o
 * Administradores.
 */
final class Destinatarios
{
    /**
     * @return Collection<int, User>
     */
    public static function conPermiso(string $permiso, ?int $sucursalId): Collection
    {
        return User::query()
            ->where('activo', true)
            ->where(fn (Builder $q) => $q
                ->role(RolFijo::Administrador->value)
                ->orWhereHas('roles.permissions', fn (Builder $p) => $p->where('name', $permiso))
                ->orWhereHas('permissions', fn (Builder $p) => $p->where('name', $permiso)))
            ->with('roles')
            ->get()
            ->filter(fn (User $usuario) => $usuario->alcanzaSucursal($sucursalId))
            ->values();
    }
}
