<?php

namespace App\Modules\Asistente\Http;

use App\Http\Controllers\Controller;
use App\Modules\Asistente\AgentePanel;
use App\Modules\Asistente\Asistente;
use App\Modules\Asistente\Configuracion;
use App\Modules\Asistente\ErrorDelAsistente;
use App\Modules\Asistente\Herramientas\ConsultarProductos;
use App\Modules\Asistente\Herramientas\VentasDelPeriodo;
use App\Modules\Reportes\Tablero\Metricas;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Asistente de IA en el panel: chat de métricas y su configuración.
 */
final class AsistenteController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('asistente.ver');
        $usuario = $this->usuario($request);
        $configuracion = Configuracion::actual();

        return Inertia::render('asistente/index', [
            'disponible' => $configuracion->lista() && $configuracion->en_panel,
            'configuracion' => $usuario->can('asistente.editar') ? [
                'proveedor' => $configuracion->proveedor ?? '',
                'modelo' => $configuracion->modelo ?? '',
                'tiene_llave' => $configuracion->api_key !== null && $configuracion->api_key !== '',
                'en_panel' => $configuracion->en_panel,
                'en_tienda' => $configuracion->en_tienda,
                'instrucciones' => $configuracion->instrucciones ?? '',
            ] : null,
            'proveedores' => array_map(fn (string $v, string $n) => ['valor' => $v, 'nombre' => $n], array_keys(Configuracion::PROVEEDORES), Configuracion::PROVEEDORES),
        ]);
    }

    public function configurar(Request $request): RedirectResponse
    {
        Gate::authorize('asistente.editar');
        $datos = $request->validate([
            'proveedor' => ['nullable', Rule::in(array_keys(Configuracion::PROVEEDORES))],
            'modelo' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/-]+$/'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'quitar_llave' => ['boolean'],
            'en_panel' => ['boolean'],
            'en_tienda' => ['boolean'],
            'instrucciones' => ['nullable', 'string', 'max:2000'],
        ]);

        $configuracion = Configuracion::actual();
        $configuracion->fill([
            'proveedor' => $datos['proveedor'] ?? null,
            'modelo' => $datos['modelo'] ?? null,
            'en_panel' => (bool) ($datos['en_panel'] ?? false),
            'en_tienda' => (bool) ($datos['en_tienda'] ?? false),
            'instrucciones' => $datos['instrucciones'] ?? null,
        ]);

        $cambioLlave = false;

        if ((bool) ($datos['quitar_llave'] ?? false)) {
            $configuracion->api_key = null;
            $cambioLlave = true;
        } elseif (filled($datos['api_key'] ?? null)) {
            $configuracion->api_key = trim((string) $datos['api_key']);
            $cambioLlave = true;
        }

        $configuracion->save();

        activity('asistente')
            ->causedBy($this->usuario($request))
            ->withProperties(['proveedor' => $configuracion->proveedor, 'modelo' => $configuracion->modelo, 'en_panel' => $configuracion->en_panel, 'en_tienda' => $configuracion->en_tienda, 'llave_cambiada' => $cambioLlave])
            ->log('Configuración del asistente actualizada');

        $this->aviso('Configuración del asistente guardada.');

        return back();
    }

    public function preguntar(Request $request, Asistente $asistente, Metricas $metricas): JsonResponse
    {
        Gate::authorize('asistente.ver');
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'mensaje' => ['required', 'string', 'max:2000'],
            'historial' => ['nullable', 'array', 'max:'.Asistente::MAX_HISTORIAL],
            'historial.*.rol' => ['required', Rule::in(['usuario', 'asistente'])],
            'historial.*.texto' => ['required', 'string', 'max:4000'],
        ]);

        if (! $asistente->disponible('panel')) {
            return response()->json(['mensaje' => 'El asistente no está encendido para el panel.'], 409);
        }

        $agente = new AgentePanel(
            new VentasDelPeriodo($usuario, SucursalDelPanel::id($request), $metricas),
            new ConsultarProductos($usuario),
            now()->translatedFormat('l j \d\e F \d\e Y'),
            Configuracion::actual()->instrucciones,
        );

        try {
            $respuesta = $asistente->preguntar($agente, $datos['mensaje'], $datos['historial'] ?? []);
        } catch (ErrorDelAsistente $error) {
            return response()->json(['mensaje' => $error->getMessage()], 502);
        }

        return response()->json(['respuesta' => $respuesta]);
    }
}
