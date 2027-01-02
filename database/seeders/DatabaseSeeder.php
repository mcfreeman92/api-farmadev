<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Clientes\Cliente;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Alcance;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sistema\Acceso\RolFijo;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Seeder;

/**
 * Datos de ejemplo para desarrollo local. En producción solo se crean los
 * permisos; el primer administrador sale de "php artisan farmadev:instalar".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(BaseSeeder::class);

        if (app()->isProduction()) {
            return;
        }

        $matriz = Sucursal::firstOrCreate(['nombre' => 'Matriz']);
        $norte = Sucursal::firstOrCreate(['nombre' => 'Sucursal Norte']);

        // Los roles de los sistemas actuales pasan a ser roles editables de ejemplo.
        $gerente = $this->rol('Gerente de sucursal', Alcance::Sucursal, [
            Acceso::PANEL,
            'usuarios.ver', 'usuarios.crear', 'usuarios.editar',
            'clientes.ver', 'clientes.crear', 'clientes.editar', 'clientes.exportar',
            'pedidos.ver', 'pedidos.editar', 'pedidos.exportar',
            'reportes.ver', 'reportes.exportar',
        ]);
        $vendedor = $this->rol('Vendedor', Alcance::Sucursal, [
            Acceso::PANEL, Acceso::ECOMMERCE,
            'clientes.ver', 'pedidos.ver', 'pedidos.crear',
        ]);
        $this->rol('Asistente', Alcance::Sucursal, [
            Acceso::PANEL, 'pedidos.ver', 'clientes.ver',
        ]);

        User::factory()->administrador()->enSucursal($matriz)->create([
            'name' => 'Administrador',
            'email' => 'admin@example.com',
        ]);
        User::factory()->conRol($gerente)->enSucursal($norte)->create([
            'name' => 'Gerente Norte',
            'email' => 'gerente@example.com',
        ]);
        User::factory()->conRol($vendedor)->enSucursal($norte)->create([
            'name' => 'Vendedor Norte',
            'email' => 'vendedor@example.com',
        ]);
        User::factory()->conRol(RolFijo::Consultor->value)->enSucursal($matriz)->create([
            'name' => 'Consultor de prueba',
            'email' => 'consultor@example.com',
        ]);
        $cliente = User::factory()->cliente()->enSucursal($matriz)->create([
            'name' => 'Cliente de prueba',
            'email' => 'cliente@example.com',
        ]);
        Cliente::factory()->for($cliente)->create();

        $this->call(DemoSeeder::class);
    }

    /**
     * @param  list<string>  $permisos
     */
    private function rol(string $nombre, Alcance $alcance, array $permisos): Rol
    {
        $rol = Rol::query()->firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
        $rol->alcance = $alcance;
        $rol->save();
        $rol->syncPermissions($permisos);

        return $rol;
    }
}
