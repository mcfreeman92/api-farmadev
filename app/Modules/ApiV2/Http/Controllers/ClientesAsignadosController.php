<?php

namespace App\Modules\ApiV2\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\Http\Middleware\OperarComoCliente;
use App\Modules\ApiV2\Problema;
use App\Modules\Clientes\Cuentas\ClientesQueAtiende;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Clientes entre los que un asistente de compra elige con quién operar.
 */
final class ClientesAsignadosController extends Controller
{
    public function __invoke(Request $request, ClientesQueAtiende $clientes): JsonResponse
    {
        $real = OperarComoCliente::usuarioReal($request);

        if (! $real instanceof User || ! $real->puedeOperarComoClientes()) {
            return Problema::respuesta(403, 'acceso-denegado', 'Tu cuenta no atiende clientes.');
        }

        return response()->json(['datos' => $clientes($real)->map(fn (User $u) => [
            'id' => $u->id,
            'nombre' => trim($u->name.' '.($u->cliente->apellidos ?? '')),
            'nombre_farmacia' => $u->cliente?->nombre_farmacia,
            'numero' => $u->cliente?->numero,
            'correo' => $u->email,
            'celular' => $u->cliente?->celular,
        ])->values()]);
    }
}
