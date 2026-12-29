<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\Http\Middleware\OperarComoCliente;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Sistema\Acceso\RolFijo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Clientes con los que puede operar quien vende (regla 13).
 */
final class VendedorController extends Controller
{
    public function clientes(Request $request): JsonResponse
    {
        $vendedor = OperarComoCliente::usuarioReal($request);

        if (! $vendedor instanceof User || ! $vendedor->puedeOperarComoClientes()) {
            return response()->json(['msg' => 'No autorizado.'], 403);
        }

        $query = User::query()
            ->role(RolFijo::Cliente->value)
            ->where('activo', true)
            ->whereHas('cliente', fn (Builder $q) => $q
                ->where('estado', EstadoCliente::Aprobado)
                ->where(fn (Builder $v) => $v->whereNull('vendedor_id')->orWhere('vendedor_id', $vendedor->id)))
            ->with('cliente')
            ->orderBy('name');

        $clientes = $vendedor->limitarASucursales($query)->get()->map(function (User $usuario) {
            $cliente = $usuario->cliente;

            return [
                'id' => $usuario->id,
                'name' => $usuario->name,
                'apellidos' => $cliente?->apellidos,
                'nombre_farmacia' => $cliente?->nombre_farmacia,
                'email' => $usuario->email,
                'num_ciente' => $cliente instanceof Cliente ? $cliente->numero : null,
                'celular' => $cliente?->celular,
                'telefono' => $cliente?->telefono,
            ];
        });

        return response()->json(['data' => $clientes]);
    }
}
