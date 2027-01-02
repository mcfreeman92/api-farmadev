<?php

namespace App\Modules\Sistema\Console;

use App\Models\User;
use App\Modules\Lealtad\Servicios\BolsaGeneral;
use App\Modules\Pedidos\SincronizarEstados;
use App\Modules\Sistema\Acceso\RolesSugeridos;
use App\Modules\Sistema\Acceso\RolFijo;
use App\Modules\Sistema\Acceso\SincronizarPermisos;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Deja lista una instalación nueva: permisos, roles fijos, la primera
 * sucursal y el primer Administrador. La contraseña se pide en pantalla y
 * nunca se pasa como argumento ni queda en el historial del shell.
 */
class InstalarCommand extends Command
{
    protected $signature = 'farmadev:instalar
        {--sucursal= : Nombre de la primera sucursal}
        {--nombre= : Nombre del primer administrador}
        {--email= : Correo del primer administrador}';

    protected $description = 'Prepara una instalación nueva: permisos, primera sucursal y primer administrador';

    public function handle(SincronizarPermisos $sincronizar, SincronizarEstados $estados, RolesSugeridos $roles, BolsaGeneral $bolsa): int
    {
        $sincronizar();
        $estados();
        $bolsa();
        $this->components->info('Permisos, roles fijos y catálogos base creados.');

        $creados = $roles->crear();

        if ($creados !== []) {
            $this->components->info('Roles de ejemplo (editables): '.implode(', ', $creados).'.');
        }

        $sucursal = Sucursal::query()->first() ?? Sucursal::create([
            'nombre' => $this->option('sucursal') ?: text('Nombre de la primera sucursal', default: 'Matriz', required: true),
        ]);

        if (User::role(RolFijo::Administrador->value)->exists()) {
            $this->components->info('Ya hay un Administrador; no se crea otro.');

            return self::SUCCESS;
        }

        $nombre = $this->option('nombre') ?: text('Nombre del administrador', required: true);
        $email = $this->option('email') ?: text('Correo del administrador', required: true);
        $clave = password('Contraseña del administrador', required: true);
        $confirmacion = password('Repite la contraseña', required: true);

        $validador = Validator::make(
            ['name' => $nombre, 'email' => $email, 'password' => $clave, 'password_confirmation' => $confirmacion],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ],
        );

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($nombre, $email, $clave, $sucursal) {
            $admin = User::create([
                'name' => $nombre,
                'email' => $email,
                'password' => $clave,
                'sucursal_id' => $sucursal->id,
            ]);
            $admin->forceFill(['email_verified_at' => now()])->save();
            $admin->assignRole(RolFijo::Administrador->value);
        });

        $this->components->info("Administrador {$email} creado. Ya puedes entrar al panel.");

        return self::SUCCESS;
    }
}
