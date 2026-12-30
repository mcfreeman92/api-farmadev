<?php

use App\Modules\Sistema\Acceso\SincronizarPermisos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * El rol editable "Vendedor" pasa a ser el fijo "Asistente de compra".
     * Sus usuarios se mudan. Si tenía permisos que el fijo no trae, el rol se
     * conserva sin usuarios como "Vendedor (anterior)". Quien podía ver o
     * editar clientes conserva la pantalla de Vendedores con su nombre nuevo.
     */
    public function up(): void
    {
        if (DB::table('roles')->doesntExist()) {
            return;
        }

        app(SincronizarPermisos::class)();

        $fijo = (int) DB::table('roles')->where('name', 'Asistente de compra')->value('id');
        $vendedor = DB::table('roles')->where('name', 'Vendedor')->value('id');

        if ($vendedor !== null) {
            foreach (DB::table('model_has_roles')->where('role_id', $vendedor)->get() as $fila) {
                DB::table('model_has_roles')->insertOrIgnore(['role_id' => $fijo, 'model_type' => $fila->model_type, 'model_id' => $fila->model_id]);
            }

            DB::table('model_has_roles')->where('role_id', $vendedor)->delete();
            $permisos = fn (int $rol) => DB::table('role_has_permissions')->where('role_id', $rol)->pluck('permission_id');

            if ($permisos((int) $vendedor)->diff($permisos($fijo))->isEmpty()) {
                DB::table('roles')->where('id', $vendedor)->delete();
            } else {
                DB::table('roles')->where('id', $vendedor)->update(['name' => 'Vendedor (anterior)']);
            }
        }

        foreach (['ver', 'editar'] as $accion) {
            $antes = DB::table('permissions')->where('name', "clientes.{$accion}")->value('id');
            $nuevo = DB::table('permissions')->where('name', "asistentes_compra.{$accion}")->value('id');

            foreach (DB::table('role_has_permissions')->where('permission_id', $antes)->where('role_id', '!=', $fijo)->pluck('role_id') as $rol) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $nuevo, 'role_id' => $rol]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('roles')->where('name', 'Asistente de compra')->update(['name' => 'Vendedor']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
