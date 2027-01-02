<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\Http\Middleware\OperarComoCliente;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\Cuentas\ClientesQueAtiende;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Clientes con los que puede operar quien vende (regla 13).
 */
final class VendedorController extends Controller
{
    public function clientes(Request $request, ClientesQueAtiende $atiende): JsonResponse
    {
        $vendedor = OperarComoCliente::usuarioReal($request);

        if (! $vendedor instanceof User || ! $vendedor->puedeOperarComoClientes()) {
            return response()->json(['msg' => 'No autorizado.'], 403);
        }

        $clientes = $atiende($vendedor)->map(function (User $usuario) {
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
