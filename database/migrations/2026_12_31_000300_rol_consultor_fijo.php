<?php

use App\Modules\Sistema\Acceso\SincronizarPermisos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * "Consultor" pasa a ser un rol fijo que solo entra a la tienda. Si la
     * instalación tenía uno propio con ese nombre, se conserva con sus
     * permisos y sus usuarios como "Consultor (anterior)".
     */
    public function up(): void
    {
        if (DB::table('roles')->doesntExist()) {
            return;
        }

        DB::table('roles')->where('name', 'Consultor')->update(['name' => 'Consultor (anterior)']);
        app(SincronizarPermisos::class)();
    }

    public function down(): void
    {
        if (DB::table('roles')->where('name', 'Consultor (anterior)')->exists()) {
            DB::table('roles')->where('name', 'Consultor')->delete();
            DB::table('roles')->where('name', 'Consultor (anterior)')->update(['name' => 'Consultor']);
        }
    }
};
