<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\ConsultaCatalogo;
use App\Modules\ApiLegado\PreciosLegado;
use App\Modules\ApiLegado\Recursos\CarritoRecurso;
use App\Modules\ApiLegado\Recursos\ProductoCortoRecurso;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Carrito\Disponibilidad;
use App\Modules\Catalogo\Producto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Carrito de la API legado. El carrito nunca se vacía solo (regla 7).
 */
final class CarritoController extends Controller
{
    public function __construct(
        private readonly ConsultaCatalogo $consulta,
        private readonly Disponibilidad $disponibilidad,
        private readonly PreciosLegado $precios,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $items = $this->items($this->cliente($request));
        $total = 0.0;
        $ahorro = 0.0;

        foreach ($items as $item) {
            $cotizacion = $item->producto instanceof Producto ? $this->precios->cotizar($item->producto, $item->cantidad) : null;

            if ($cotizacion === null) {
                continue;
            }

            $total += $cotizacion->total;
            // El backend anterior daba el ahorro sin IVA.
            $ahorro += $cotizacion->descuento / (1 + $cotizacion->ivaTasa / 100);
        }

        return response()->json([
            'data' => CarritoRecurso::collection($items)->resolve($request),
            'amount_all' => round($total, 2),
            'amount_save' => round($ahorro, 2),
        ]);
    }

    public function show(Request $request, string $id): CarritoRecurso|JsonResponse
    {
        $item = $this->items($this->cliente($request))->firstWhere('id', (int) $id);

        return $item instanceof CarritoItem ? CarritoRecurso::make($item) : $this->noEncontrado();
    }

    public function store(Request $request): JsonResponse
    {
        $cliente = $this->cliente($request);
        $datos = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('activo', true)->whereNull('deleted_at')],
            'cant' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $producto = $this->producto((int) $datos['product_id']);

        if ($rechazo = $this->rechazoPorPrecio($producto)) {
            return $rechazo;
        }

        if ($this->disponibilidad->existencia($producto, (int) $cliente->sucursal_id) <= 0) {
            return $this->respuesta('No hay stock disponible para el producto: '.$producto->nombre.'.', 'no-stock', $producto, 400);
        }

        $disponible = $this->disponibilidad->maximo($cliente, $producto);

        if ($disponible <= 0) {
            return $this->respuesta(
                'No se puede añadir el producto al carrito. Ya alcanzó el límite permitido para el producto: '.$producto->nombre.'.',
                'limit-exceeded', $producto, 400,
            );
        }

        $cantidad = min((int) $datos['cant'], $disponible);
        $item = CarritoItem::query()->firstOrNew(['user_id' => $cliente->id, 'producto_id' => $producto->id]);
        $item->cantidad = ($item->exists ? $item->cantidad : 0) + $cantidad;
        $item->save();

        if ($cantidad < (int) $datos['cant']) {
            return $this->respuesta(
                'La cantidad solicitada excede el límite disponible ('.$disponible.') para el producto: '.$producto->nombre.'. Se ha añadido la cantidad máxima permitida.',
                'limit-exceeded', $producto, 400,
            );
        }

        return $this->respuesta('Producto añadido al carrito', 'success', $producto);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $cliente = $this->cliente($request);
        $datos = $request->validate([
            'product_id' => ['required', 'integer'],
            'cant' => ['required', 'integer', 'max:100000'],
        ]);

        $item = CarritoItem::query()
            ->where('user_id', $cliente->id)
            ->where('producto_id', (int) $datos['product_id'])
            ->find((int) $id);

        if (! $item instanceof CarritoItem) {
            return response()->json(['msg' => 'No se encuentra ese producto en su carrito.', 'code' => 'product-not-found'], 404);
        }

        $producto = $this->producto($item->producto_id);
        $cantidad = min((int) $datos['cant'], $this->disponibilidad->maximo($cliente, $producto, contarCarrito: false));

        if ($cantidad <= 0) {
            $item->delete();

            return response()->json([
                'msg' => 'No se puede actualizar el producto en el carrito. La cantidad no puede ser menor o igual a 0.',
                'code' => 'invalid-quantity',
            ], 400);
        }

        $item->update(['cantidad' => $cantidad]);

        return $this->respuesta('Producto actualizado en el carrito', 'success', $producto);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $borrados = CarritoItem::query()->where('user_id', $this->cliente($request)->id)->whereKey((int) $id)->delete();

        return $borrados > 0
            ? response()->json(['msg' => 'Producto Eliminado del carrito', 'code' => 'success'])
            : $this->noEncontrado();
    }

    public function destroyAll(Request $request): JsonResponse
    {
        CarritoItem::query()->where('user_id', $this->cliente($request)->id)->delete();

        return response()->json(['msg' => 'Productos Eliminados del carrito', 'code' => 'success']);
    }

    /**
     * Ruta pública del backend anterior que borraba carritos viejos. Los
     * carritos ya no se vacían solos (regla 7): el administrador los vacía
     * desde el panel. Se deja la ruta para no romper fronts que la llamen.
     */
    public function limpiarVencidos(): JsonResponse
    {
        return response()->json(['msg' => 'No hay carritos para limpiar.', 'code' => 'no-action']);
    }

    /**
     * @return Collection<int, CarritoItem>
     */
    private function items(User $cliente): Collection
    {
        return CarritoItem::query()
            ->where('user_id', $cliente->id)
            ->with(['producto' => fn ($q) => $q->with($this->consulta->relaciones())])
            ->orderBy('id')
            ->get();
    }

    private function producto(int $id): Producto
    {
        return Producto::query()->with($this->consulta->relacionesCortas())->findOrFail($id);
    }

    /**
     * Regla 8: un producto sin precio en la sucursal del cliente no se vende.
     */
    private function rechazoPorPrecio(Producto $producto): ?JsonResponse
    {
        if ($producto->precioEnSucursal?->precio !== null) {
            return null;
        }

        return $this->respuesta('El producto '.$producto->nombre.' no tiene precio en tu sucursal.', 'sin-precio', $producto, 400);
    }

    private function respuesta(string $mensaje, string $codigo, Producto $producto, int $estado = 200): JsonResponse
    {
        return response()->json([
            'msg' => $mensaje,
            'code' => $codigo,
            'product' => ProductoCortoRecurso::make($producto),
        ], $estado);
    }

    private function noEncontrado(): JsonResponse
    {
        return response()->json(['msg' => 'No se encuentra ese producto en su carrito.', 'code' => 'not-found'], 404);
    }

    private function cliente(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
