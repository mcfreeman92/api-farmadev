<?php

namespace App\Modules\Integraciones\Api;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Producto;
use App\Modules\Inventario\Existencias;
use App\Modules\Inventario\TipoMovimiento;
use App\Modules\Precios\Precio;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Precio y existencia por producto (SKU) y sucursal (código de almacén).
 */
final class PreciosController extends Controller
{
    public function listar(Request $request): JsonResponse
    {
        $this->autorizar($request, 'leer');
        $filtros = $request->validate([
            'producto' => ['string', 'max:60'],
            'sucursal' => ['string', 'max:50'],
            'pagina' => ['integer', 'min:1'],
            'por_pagina' => ['integer', 'min:1', 'max:200'],
        ]);
        $pagina = Precio::query()
            ->with(['producto:id,sku', 'sucursal:id,codigo_almacen'])
            ->whereHas('producto', fn (Builder $c) => $c->when($filtros['producto'] ?? null, fn (Builder $w, string $sku) => $w->where('sku', $sku)))
            ->whereHas('sucursal', fn (Builder $c) => $c->whereNotNull('codigo_almacen')
                ->when($filtros['sucursal'] ?? null, fn (Builder $w, string $codigo) => $w->where('codigo_almacen', $codigo)))
            ->orderBy('id')
            ->paginate((int) ($filtros['por_pagina'] ?? 50), pageName: 'pagina');

        return response()->json([
            'datos' => array_map(fn (Precio $f) => [
                'producto' => $f->producto?->sku,
                'sucursal' => $f->sucursal?->codigo_almacen,
                'precio' => $f->precio === null ? null : (float) $f->precio,
                'existencia' => $f->existencia,
                'existencia_minima' => $f->existencia_minima,
            ], $pagina->items()),
            'pagina' => $pagina->currentPage(),
            'paginas' => $pagina->lastPage(),
            'total' => $pagina->total(),
        ]);
    }

    public function lote(Request $request, Existencias $existencias): JsonResponse
    {
        $llave = $this->autorizar($request, 'escribir');
        $filas = $request->validate([
            'filas' => ['required', 'list', 'max:'.IntegracionController::MAX_LOTE],
            'filas.*' => ['required', 'array'],
        ])['filas'];
        $texto = fn (string $campo): array => array_values(array_filter(array_column($filas, $campo), is_string(...)));
        $productos = Producto::query()->whereIn('sku', $texto('producto'))->pluck('id', 'sku');
        $sucursales = Sucursal::query()->whereIn('codigo_almacen', $texto('sucursal'))->pluck('id', 'codigo_almacen');
        $resultados = [];
        $correctas = 0;

        foreach ($filas as $fila) {
            $validador = Validator::make($fila, [
                'producto' => ['required', 'string'],
                'sucursal' => ['required', 'string'],
                'precio' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
                'existencia' => ['integer', 'min:0', 'max:9999999'],
                'existencia_minima' => ['integer', 'min:0', 'max:9999999'],
            ]);
            $errores = $validador->errors()->toArray();

            foreach (['producto' => $productos, 'sucursal' => $sucursales] as $campo => $ids) {
                if (! isset($errores[$campo]) && ! isset($ids[$fila[$campo]])) {
                    $errores[$campo] = ['No existe.'];
                }
            }

            foreach (array_diff(array_keys($fila), ['producto', 'sucursal', 'precio', 'existencia', 'existencia_minima']) as $campo) {
                $errores[$campo] = ['Este campo no existe.'];
            }

            $resultado = ['producto' => $fila['producto'] ?? null, 'sucursal' => $fila['sucursal'] ?? null];

            if ($errores !== []) {
                $resultados[] = [...$resultado, 'resultado' => 'error', 'errores' => $errores];

                continue;
            }

            DB::transaction(function () use ($fila, $productos, $sucursales, $existencias, $llave) {
                $par = ['producto_id' => (int) $productos[$fila['producto']], 'sucursal_id' => (int) $sucursales[$fila['sucursal']]];
                $cambios = [];

                // Precio nulo deja el producto sin precio; si no viene, se conserva.
                if (array_key_exists('precio', $fila)) {
                    $cambios['precio'] = $fila['precio'] === null ? null : round((float) $fila['precio'], 2);
                }

                if (isset($fila['existencia_minima'])) {
                    $cambios['existencia_minima'] = (int) $fila['existencia_minima'];
                }

                if ($cambios !== []) {
                    Precio::query()->updateOrCreate($par, $cambios);
                }

                if (isset($fila['existencia'])) {
                    $existencias->mover($par['producto_id'], $par['sucursal_id'], TipoMovimiento::Sincronizacion, (int) $fila['existencia'], 'API: '.$llave->nombre);
                }
            });
            $correctas++;
            $resultados[] = [...$resultado, 'resultado' => 'actualizado'];
        }

        activity('integraciones')
            ->withProperties(['llave' => $llave->nombre, 'recurso' => 'precios', 'correctas' => $correctas, 'errores' => count($filas) - $correctas])
            ->log('API de integración: precios actualizados');

        return response()->json(['correctas' => $correctas, 'errores' => count($filas) - $correctas, 'resultados' => $resultados]);
    }

    private function autorizar(Request $request, string $accion): LlaveIntegracion
    {
        abort_unless(RecursoApi::Precios->activo(), 404);
        $llave = $request->attributes->get('llave');
        abort_unless($llave instanceof LlaveIntegracion, 401);
        abort_unless($llave->puede('precios', $accion), 403, "La llave no tiene el permiso precios:{$accion}.");

        return $llave;
    }
}
