<?php

namespace App\Modules\Asistente\Http;

use App\Http\Controllers\Controller;
use App\Modules\ApiV2\Problema;
use App\Modules\Asistente\AgenteTienda;
use App\Modules\Asistente\Asistente;
use App\Modules\Asistente\Configuracion;
use App\Modules\Asistente\ErrorDelAsistente;
use App\Modules\Asistente\Herramientas\BuscarEnCatalogo;
use App\Modules\Asistente\Herramientas\ProponerPedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API v2: el cliente platica con el asistente de la tienda. Si el
 * asistente arma un pedido, viene en "propuesta"; el front lo confirma
 * pasando cada renglón por PUT /carrito/renglones.
 */
final class AsistenteTiendaController extends Controller
{
    public function __invoke(Request $request, Asistente $asistente): JsonResponse
    {
        $cliente = $this->usuario($request);
        $datos = $request->validate([
            'mensaje' => ['required', 'string', 'max:1000'],
            'historial' => ['nullable', 'array', 'max:'.Asistente::MAX_HISTORIAL],
            'historial.*.rol' => ['required', Rule::in(['usuario', 'asistente'])],
            'historial.*.texto' => ['required', 'string', 'max:4000'],
        ]);

        if (! $cliente->esCliente() || ! $cliente->puedeComprar() || ! $asistente->disponible('tienda')) {
            return Problema::respuesta(404, 'asistente-apagado', 'El asistente no está disponible.');
        }

        $proponer = app()->make(ProponerPedido::class, ['cliente' => $cliente]);
        $agente = new AgenteTienda(app(BuscarEnCatalogo::class), $proponer, (string) config('farmadev.marca.nombre'), Configuracion::actual()->instrucciones);

        try {
            $respuesta = $asistente->preguntar($agente, $datos['mensaje'], $datos['historial'] ?? []);
        } catch (ErrorDelAsistente $error) {
            return Problema::respuesta(502, 'asistente-sin-respuesta', $error->getMessage());
        }

        return response()->json([
            'respuesta' => $respuesta,
            'propuesta' => $proponer->renglones === [] ? null : [
                'renglones' => $proponer->renglones,
                'total' => number_format(array_sum(array_map(fn (array $r) => (float) $r['total'], $proponer->renglones)), 2, '.', ''),
            ],
        ]);
    }
}
