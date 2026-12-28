<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ApiLegado\Recursos\RutaRecurso;
use App\Modules\ApiLegado\Recursos\SucursalRecurso;
use App\Modules\Clientes\Ruta;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Datos públicos para el registro: sucursales y rutas activas.
 */
final class SucursalesController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return SucursalRecurso::collection(Sucursal::query()->where('activa', true)->orderBy('id')->get());
    }

    public function show(string $id): SucursalRecurso|JsonResponse
    {
        $sucursal = Sucursal::query()->where('activa', true)->find((int) $id);

        return $sucursal instanceof Sucursal ? SucursalRecurso::make($sucursal) : response()->json(['data' => null]);
    }

    public function rutas(): AnonymousResourceCollection
    {
        return RutaRecurso::collection(Ruta::query()->where('activa', true)->orderBy('nombre')->get());
    }
}
