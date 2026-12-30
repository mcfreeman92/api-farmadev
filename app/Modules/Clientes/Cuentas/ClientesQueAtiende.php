<?php

namespace App\Modules\Clientes\Cuentas;

use App\Models\User;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Sistema\Acceso\RolFijo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Clientes con los que alguien puede entrar a la tienda. Da lo mismo que
 * User::puedeOperarComo(), pero en una consulta.
 */
final class ClientesQueAtiende
{
    /**
     * @return Collection<int, User>
     */
    public function __invoke(User $quien): Collection
    {
        $consulta = User::query()
            ->role(RolFijo::Cliente->value)
            ->where('activo', true)
            ->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', RolFijo::Consultor->value))
            ->whereHas('cliente', fn (Builder $c) => $c
                ->where('estado', EstadoCliente::Aprobado)
                ->where(fn (Builder $v) => $v
                    ->where('vendedor_id', $quien->id)
                    ->when(! $quien->soloSuCartera(), fn (Builder $w) => $w->orWhereNull('vendedor_id'))))
            ->with('cliente')
            ->orderBy('name');

        return $quien->limitarASucursales($consulta)->get();
    }
}
