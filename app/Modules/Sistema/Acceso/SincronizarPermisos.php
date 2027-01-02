<?php

namespace App\Modules\Sistema\Acceso;

use App\Modules\Modulo;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea los permisos de todos los módulos y los roles fijos. Es idempotente:
 * se corre al instalar y en cada despliegue para sumar permisos nuevos.
 */
final class SincronizarPermisos
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function __invoke(): void
    {
        $this->registrar->forgetCachedPermissions();

        $nombres = [...Acceso::todos()];

        foreach (Modulo::cases() as $modulo) {
            array_push($nombres, ...$modulo->permisos());
        }

        foreach ($nombres as $nombre) {
            Permission::findOrCreate($nombre, 'web');
        }

        // El Administrador no necesita permisos asignados: Gate::before le da todo.
        Rol::findOrCreate(RolFijo::Administrador->value, 'web');

        Rol::findOrCreate(RolFijo::Cliente->value, 'web')
            ->syncPermissions([Acceso::ECOMMERCE]);
        // Que no pueda comprar no depende de permisos: ver User::puedeComprar().
        Rol::findOrCreate(RolFijo::Consultor->value, 'web')
            ->syncPermissions([Acceso::ECOMMERCE]);

        $this->registrar->forgetCachedPermissions();
    }
}
