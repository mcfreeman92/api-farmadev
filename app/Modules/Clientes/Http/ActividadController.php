<?php

namespace App\Modules\Clientes\Http;

use App\Http\Controllers\Controller;
use App\Modules\Clientes\ActividadCliente;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Los fronts avisan cada rato en qué pantalla está el cliente. Con eso el
 * panel muestra quién está conectado. Es una ruta nueva: los fronts que no
 * la llamen siguen funcionando igual.
 */
final class ActividadController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'plataforma' => ['required', 'string', 'in:web,android,ios,otra'],
            'pantalla' => ['nullable', 'string', 'max:120'],
        ]);

        if ($usuario->esCliente()) {
            ActividadCliente::query()->updateOrCreate(
                ['user_id' => $usuario->id],
                ['plataforma' => $datos['plataforma'], 'pantalla' => $datos['pantalla'] ?? null, 'visto_en' => now()],
            );
        }

        return response()->noContent();
    }
}
