<?php

namespace App\Modules\Clientes\Cuentas;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Modules\Sistema\Acceso\RolFijo;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Alta, edición y estado de las cuentas de un rol fijo que tiene su propio
 * módulo. El rol lo pone el servidor; quien llena el formulario no lo elige.
 */
trait GestionaCuentas
{
    use PasswordValidationRules;

    abstract protected function rolDeLasCuentas(): RolFijo;

    /**
     * Cuentas del rol que alcanza quien pregunta, en la sucursal elegida.
     *
     * @return Builder<User>
     */
    protected function cuentas(Request $request): Builder
    {
        $consulta = User::query()->whereHas('roles', fn (Builder $r) => $r->where('name', $this->rolDeLasCuentas()->value));

        return SucursalDelPanel::limitar($request, $this->usuario($request)->limitarASucursales($consulta));
    }

    /**
     * Si la cuenta tiene además un rol interno, cambiarla es cambiar a un
     * usuario interno: hace falta también el permiso de ese módulo. Así
     * nadie le cambia la contraseña a un Administrador desde aquí.
     */
    protected function asegurarCuenta(Request $request, User $cuenta, bool $paraCambiar = true): void
    {
        abort_unless($cuenta->hasRole($this->rolDeLasCuentas()->value) && $this->usuario($request)->alcanzaSucursal($cuenta->sucursal_id), 404);

        if ($paraCambiar && $cuenta->esInterno()) {
            Gate::authorize('update', $cuenta);
        }
    }

    protected function guardarCuenta(Request $request, ?User $cuenta): User
    {
        $actor = $this->usuario($request);
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($cuenta?->id)],
            'password' => $cuenta === null
                ? $this->passwordRules()
                : ['nullable', ...array_filter($this->passwordRules(), fn ($regla) => $regla !== 'required')],
            'sucursal_id' => [
                'required', 'integer',
                Rule::exists(Sucursal::class, 'id')->where('activa', true),
                fn (string $atributo, mixed $valor, \Closure $fallar) => $actor->alcanzaSucursal((int) $valor) ?: $fallar('No puedes asignar cuentas a esa sucursal.'),
            ],
        ], attributes: ['name' => 'nombre', 'email' => 'correo', 'password' => 'contraseña', 'sucursal_id' => 'sucursal']);

        return DB::transaction(function () use ($cuenta, $datos) {
            $cuenta ??= new User;
            $cuenta->fill(['name' => $datos['name'], 'email' => $datos['email'], 'sucursal_id' => (int) $datos['sucursal_id']]);
            $conClaveNueva = filled($datos['password'] ?? null);

            if ($conClaveNueva) {
                $cuenta->password = $datos['password'];
            }

            $eraNueva = ! $cuenta->exists;
            $cuenta->save();

            if ($eraNueva) {
                $cuenta->assignRole($this->rolDeLasCuentas()->value);
            } elseif ($conClaveNueva) {
                $cuenta->tokens()->delete();
            }

            return $cuenta;
        });
    }

    /**
     * No se borran, para no perder el rastro de lo que hicieron: se
     * desactivan y se les cortan las sesiones.
     */
    protected function alternarCuenta(User $cuenta): void
    {
        $cuenta->update(['activo' => ! $cuenta->activo]);

        if (! $cuenta->activo) {
            $cuenta->tokens()->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function datosDelFormulario(Request $request, ?User $cuenta): array
    {
        return [
            'cuenta' => $cuenta === null ? null : [
                'id' => $cuenta->id,
                'name' => $cuenta->name,
                'email' => $cuenta->email,
                'sucursal_id' => $cuenta->sucursal_id,
            ],
            'sucursales' => $this->usuario($request)->limitarASucursales(Sucursal::query(), 'id')
                ->where('activa', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre']),
        ];
    }
}
