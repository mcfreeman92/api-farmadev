<?php

namespace App\Modules\Clientes\Http;

use App\Http\Controllers\Controller;
use App\Modules\Clientes\Ruta;
use App\Modules\Clientes\RutaHorario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Días y horarios de reparto de una ruta.
 */
final class HorariosRutaController extends Controller
{
    public function edit(Request $request, Ruta $ruta): Response
    {
        Gate::authorize('clientes.ver');
        $this->asegurar($request, $ruta);
        $actuales = $ruta->horarios->keyBy('dia');

        return Inertia::render('rutas/horarios', [
            'ruta' => ['id' => $ruta->id, 'nombre' => $ruta->nombre],
            'dias' => array_map(fn (int $dia, string $nombre) => [
                'dia' => $dia,
                'nombre' => $nombre,
                'activo' => $actuales->has($dia),
                'hora_corte' => substr((string) $actuales->get($dia)?->hora_corte, 0, 5),
                'entrega_desde' => substr((string) $actuales->get($dia)?->entrega_desde, 0, 5),
                'entrega_hasta' => substr((string) $actuales->get($dia)?->entrega_hasta, 0, 5),
                'nota' => (string) $actuales->get($dia)?->nota,
            ], array_keys(RutaHorario::DIAS), RutaHorario::DIAS),
            'puedeEditar' => $this->usuario($request)->can('clientes.editar'),
        ]);
    }

    public function update(Request $request, Ruta $ruta): RedirectResponse
    {
        Gate::authorize('clientes.editar');
        $this->asegurar($request, $ruta);
        abort_if($ruta->sucursal_id === null && ! $this->usuario($request)->tieneAlcanceGlobal(), 403);

        $datos = $request->validate([
            'dias' => ['required', 'array', 'size:7'],
            'dias.*.dia' => ['required', 'integer', 'between:1,7', 'distinct'],
            'dias.*.activo' => ['required', 'boolean'],
            'dias.*.hora_corte' => ['nullable', 'date_format:H:i'],
            'dias.*.entrega_desde' => ['nullable', 'date_format:H:i'],
            'dias.*.entrega_hasta' => ['nullable', 'date_format:H:i'],
            'dias.*.nota' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($ruta, $datos) {
            foreach ($datos['dias'] as $fila) {
                if (! $fila['activo']) {
                    $ruta->horarios()->where('dia', $fila['dia'])->delete();

                    continue;
                }

                RutaHorario::query()->updateOrCreate(
                    ['ruta_id' => $ruta->id, 'dia' => (int) $fila['dia']],
                    [
                        'hora_corte' => $fila['hora_corte'] ?? null,
                        'entrega_desde' => $fila['entrega_desde'] ?? null,
                        'entrega_hasta' => $fila['entrega_hasta'] ?? null,
                        'nota' => $fila['nota'] ?? null,
                    ],
                );
            }
        });

        activity('clientes')->performedOn($ruta)->log('Horarios de ruta actualizados');
        $this->aviso('Horarios guardados.');

        return back();
    }

    private function asegurar(Request $request, Ruta $ruta): void
    {
        $usuario = $this->usuario($request);
        abort_unless($ruta->sucursal_id === null || $usuario->alcanzaSucursal($ruta->sucursal_id), 404);
    }
}
