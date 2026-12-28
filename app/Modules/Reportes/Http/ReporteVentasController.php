<?php

namespace App\Modules\Reportes\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Reportes\ReporteVentas;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReporteVentasController extends Controller
{
    public function __invoke(Request $request, ReporteVentas $reporte): StreamedResponse
    {
        Gate::authorize('reportes.exportar');

        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        $datos = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde', 'before_or_equal:'.Carbon::parse((string) $request->input('desde'))->addYear()->toDateString()],
            'sucursal' => ['nullable', 'integer', Rule::exists('sucursales', 'id')],
            'detalle' => ['nullable', 'boolean'],
        ], ['hasta.before_or_equal' => 'El reporte abarca máximo un año.']);

        $sucursal = isset($datos['sucursal']) ? (int) $datos['sucursal'] : null;
        abort_if($sucursal !== null && ! $usuario->alcanzaSucursal($sucursal), 403);

        return $reporte->descargar(
            $usuario,
            Carbon::createFromFormat('Y-m-d', $datos['desde'], config('app.timezone')) ?: now(),
            Carbon::createFromFormat('Y-m-d', $datos['hasta'], config('app.timezone')) ?: now(),
            $sucursal,
            (bool) ($datos['detalle'] ?? false),
        );
    }
}
