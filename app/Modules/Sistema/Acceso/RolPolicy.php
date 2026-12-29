<?php

namespace App\Modules\Sistema\Acceso;

use App\Models\User;
use App\Modules\Accion;
use App\Modules\Modulo;

class RolPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Modulo::Roles->permiso(Accion::Ver));
    }

    public function create(User $user): bool
    {
        return $user->can(Modulo::Roles->permiso(Accion::Crear));
    }

    public function update(User $user, Rol $rol): bool
    {
        return ! $rol->esFijo() && $user->can(Modulo::Roles->permiso(Accion::Editar));
    }

    public function delete(User $user, Rol $rol): bool
    {
        return ! $rol->esFijo() && $user->can(Modulo::Roles->permiso(Accion::Eliminar));
    }
}
