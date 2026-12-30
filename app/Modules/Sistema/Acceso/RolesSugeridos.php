<?php

namespace App\Modules\Sistema\Acceso;

use App\Modules\Accion;
use App\Modules\Modulo;
use Spatie\Permission\Models\Permission;

/**
 * Roles de ejemplo que se crean al instalar (los del panel de referencia).
 * Son editables: si ya existe un rol con ese nombre, no se toca.
 */
final class RolesSugeridos
{
    /**
     * @return list<string> nombres de los roles que se crearon
     */
    public function crear(): array
    {
        $creados = [];

        foreach ($this->definiciones() as $nombre => [$alcance, $permisos]) {
            if (Rol::query()->where('name', $nombre)->exists()) {
                continue;
            }

            $rol = Rol::create(['name' => $nombre, 'guard_name' => 'web', 'alcance' => $alcance]);
            $rol->syncPermissions(array_values(array_intersect($permisos, Permission::query()->pluck('name')->all())));
            $creados[] = $nombre;
        }

        return $creados;
    }

    /**
     * @return array<string, array{0: Alcance, 1: array<array-key, string>}>
     */
    private function definiciones(): array
    {
        $todo = fn (Modulo ...$modulos) => array_merge(...array_map(fn (Modulo $m) => $m->permisos(), $modulos));
        $ver = fn (Modulo ...$modulos) => array_map(fn (Modulo $m) => $m->permiso(Accion::Ver), $modulos);

        return [
            'Propietario' => [Alcance::Global, [Acceso::PANEL, ...$todo(...Modulo::cases())]],
            'Coordinador Comercial' => [Alcance::Global, [
                Acceso::PANEL,
                ...$todo(Modulo::Clientes, Modulo::Pedidos, Modulo::Precios, Modulo::Facturacion),
                ...$ver(Modulo::Catalogo, Modulo::Inventario, Modulo::Lealtad, Modulo::Reportes, Modulo::Asistente),
                Modulo::Reportes->permiso(Accion::Exportar),
            ]],
            'Responsable de Inventario' => [Alcance::Sucursal, [
                Acceso::PANEL,
                ...$todo(Modulo::Inventario),
                Modulo::Catalogo->permiso(Accion::Ver), Modulo::Catalogo->permiso(Accion::Editar), Modulo::Catalogo->permiso(Accion::Exportar),
                ...$ver(Modulo::Precios, Modulo::Pedidos),
            ]],
            'Gerente de sucursal' => [Alcance::Sucursal, [
                Acceso::PANEL,
                ...$todo(Modulo::Clientes, Modulo::Pedidos, Modulo::Facturacion, Modulo::Inventario),
                ...$ver(Modulo::Catalogo, Modulo::Precios, Modulo::Lealtad, Modulo::Reportes, Modulo::Usuarios),
                // Con alcance de sucursal solo prepara y entrega los canjes de la suya.
                Modulo::Lealtad->permiso(Accion::Editar),
            ]],
            'Vendedor' => [Alcance::Sucursal, [Acceso::PANEL, Acceso::OPERAR_COMO_CLIENTE, ...$ver(Modulo::Clientes, Modulo::Pedidos, Modulo::Catalogo)]],
        ];
    }
}
