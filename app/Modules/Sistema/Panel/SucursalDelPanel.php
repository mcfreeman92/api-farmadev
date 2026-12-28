<?php

namespace App\Modules\Sistema\Panel;

use App\Models\User;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Sucursal elegida en el selector del encabezado del panel. Quien tiene
 * alcance de sucursal siempre ve la suya; quien tiene alcance global puede
 * elegir una o ver todas (null).
 */
final class SucursalDelPanel
{
    public const SESION = 'panel.sucursal';

    public static function id(Request $request): ?int
    {
        $usuario = $request->user();

        if (! $usuario instanceof User) {
            return null;
        }

        if (! $usuario->tieneAlcanceGlobal()) {
            return $usuario->sucursal_id;
        }

        $elegida = $request->session()->get(self::SESION);

        return is_int($elegida) ? $elegida : null;
    }

    /**
     * Limita una consulta a la sucursal elegida (o a la del usuario).
     *
     * @template TBuilder of Builder<*>
     *
     * @param  TBuilder  $consulta
     * @return TBuilder
     */
    public static function limitar(Request $request, Builder $consulta, string $columna = 'sucursal_id'): Builder
    {
        $id = self::id($request);

        return $id === null ? $consulta : $consulta->where($columna, $id);
    }

    /**
     * @return list<array{id: int, nombre: string}>
     */
    public static function opciones(User $usuario): array
    {
        return array_values(Sucursal::query()
            ->when(! $usuario->tieneAlcanceGlobal(), fn (Builder $q) => $q->whereKey($usuario->sucursal_id))
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn (Sucursal $s) => ['id' => $s->id, 'nombre' => $s->nombre])
            ->all());
    }
}
