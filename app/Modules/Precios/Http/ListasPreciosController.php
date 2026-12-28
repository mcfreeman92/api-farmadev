<?php

namespace App\Modules\Precios\Http;

use App\Http\Controllers\Controller;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\Ruta;
use App\Modules\Precios\ListaPrecio;
use App\Modules\Precios\ListaPrecioProducto;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Productos y precios de una lista de precios. La lista en sí (nombre,
 * activa) se edita en los catálogos genéricos.
 */
final class ListasPreciosController extends Controller
{
    public function show(Request $request, ListaPrecio $lista): Response
    {
        Gate::authorize('precios.ver');
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));

        $productos = $lista->productos()
            ->with('producto:id,sku,nombre')
            ->when($q !== '', fn (Builder $c) => $c->whereHas('producto', fn (Builder $p) => $p->where('nombre', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")))
            ->orderBy('id', 'desc')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (ListaPrecioProducto $f) => [
                'id' => $f->id,
                'producto_id' => $f->producto_id,
                'sku' => $f->producto->sku ?? '',
                'producto' => $f->producto->nombre ?? '',
                'precio' => (string) $f->precio,
            ]);

        return Inertia::render('listas-precios/show', [
            'lista' => ['id' => $lista->id, 'nombre' => $lista->nombre, 'activa' => $lista->activa],
            'productos' => $productos,
            'q' => $q,
            'asignada' => [
                'clientes' => Cliente::query()->where('lista_precio_id', $lista->id)->count(),
                'rutas' => Ruta::query()->where('lista_precio_id', $lista->id)->pluck('nombre')->all(),
                'sucursales' => Sucursal::query()->where('lista_precio_id', $lista->id)->pluck('nombre')->all(),
            ],
            'puedeEditar' => $this->usuario($request)->can('precios.editar'),
        ]);
    }

    public function guardar(Request $request, ListaPrecio $lista): RedirectResponse
    {
        Gate::authorize('precios.editar');
        $datos = $request->validate([
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')],
            'precio' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);

        ListaPrecioProducto::query()->updateOrCreate(
            ['lista_precio_id' => $lista->id, 'producto_id' => (int) $datos['producto_id']],
            ['precio' => round((float) $datos['precio'], 2)],
        );
        activity('precios')->performedOn($lista)->withProperties($datos)->log('Precio de lista guardado');
        $this->aviso('Precio guardado en la lista.');

        return back();
    }

    public function quitar(Request $request, ListaPrecio $lista, ListaPrecioProducto $fila): RedirectResponse
    {
        Gate::authorize('precios.editar');
        abort_unless($fila->lista_precio_id === $lista->id, 404);

        $fila->delete();
        activity('precios')->performedOn($lista)->withProperties(['producto_id' => $fila->producto_id])->log('Producto quitado de la lista');
        $this->aviso('Producto quitado de la lista.');

        return back();
    }
}
