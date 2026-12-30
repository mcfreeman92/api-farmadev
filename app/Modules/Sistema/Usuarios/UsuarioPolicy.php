<?php

namespace App\Modules\Sistema\Usuarios;

use App\Models\User;
use App\Modules\Accion;
use App\Modules\Modulo;

/**
 * Usuarios internos del panel. Quien tiene alcance por sucursal solo
 * gestiona a los de su sucursal, y solo un Administrador gestiona a otro
 * Administrador.
 */
class UsuarioPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Modulo::Usuarios->permiso(Accion::Ver));
    }

    public function create(User $actor): bool
    {
        return $actor->can(Modulo::Usuarios->permiso(Accion::Crear));
    }

    public function update(User $actor, User $usuario): bool
    {
        return $actor->can(Modulo::Usuarios->permiso(Accion::Editar))
            && $this->loAlcanza($actor, $usuario);
    }

    /**
     * Desactivar o reactivar. Los usuarios no se borran para no perder el
     * rastro de lo que hicieron.
     */
    public function cambiarEstado(User $actor, User $usuario): bool
    {
        return $actor->can(Modulo::Usuarios->permiso(Accion::Eliminar))
            && $actor->isNot($usuario)
            && $this->loAlcanza($actor, $usuario);
    }

    private function loAlcanza(User $actor, User $usuario): bool
    {
        if (! $usuario->esInterno()) {
            return false;
        }

        if ($usuario->esAdministrador() && ! $actor->esAdministrador()) {
            return false;
        }

        return $actor->alcanzaSucursal($usuario->sucursal_id);
    }
}
