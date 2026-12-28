<?php

namespace App\Modules\Reportes\Tablero;

use App\Http\Controllers\Controller;
use App\Modules\Modulo;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class TableroController extends Controller
{
    public function __invoke(Request $request, Metricas $metricas): Response
    {
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'dias' => ['nullable', 'integer', Rule::in([7, 14, 30, 90])],
            'desde' => ['nullable', 'date_format:Y-m-d', 'required_with:hasta'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde', 'required_with:desde'],
        ]);

        $zona = (string) config('app.timezone');

        if (isset($datos['desde'], $datos['hasta'])) {
            $desde = Carbon::createFromFormat('Y-m-d', $datos['desde'], $zona) ?: now();
            $hasta = Carbon::createFromFormat('Y-m-d', $datos['hasta'], $zona) ?: now();
            $desde = $desde->max($hasta->copy()->subDays(365));
        } else {
            $dias = (int) ($datos['dias'] ?? 30);
            $hasta = now($zona);
            $desde = $hasta->copy()->subDays($dias - 1);
        }

        $puedeVer = Modulo::Pedidos->activo() && $usuario->can('pedidos.ver');

        return Inertia::render('dashboard', [
            'nombre' => strtok($usuario->name, ' ') ?: $usuario->name,
            'metricas' => $puedeVer
                ? $metricas->calcular($usuario, SucursalDelPanel::id($request), $desde, $hasta, $usuario->esAdministrador() || $usuario->can('reportes.ver'))
                : null,
            'filtro' => [
                'dias' => isset($datos['desde']) ? null : (int) ($datos['dias'] ?? 30),
                'desde' => $desde->toDateString(),
                'hasta' => $hasta->toDateString(),
            ],
        ]);
    }
}
