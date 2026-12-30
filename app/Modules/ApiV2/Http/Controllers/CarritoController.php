<?php

namespace App\Modules\ApiV2\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiV2\Formato;
use App\Modules\ApiV2\Importe;
use App\Modules\ApiV2\Problema;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Carrito\Disponibilidad;
use App\Modules\Catalogo\Producto;
use App\Modules\Pedidos\Crear\ErrorDePedido;
use App\Modules\Pedidos\Crear\RevisarPedido;
use App\Modules\Pedidos\Crear\SolicitudPedido;
use App\Modules\Precios\Precio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class CarritoController extends Controller
{
    public function __construct(
        private readonly RevisarPedido $revisar,
        private readonly Formato $formato,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->carrito($this->cliente($request)));
    }

    public function vaciar(Request $request): Response
    {
        CarritoItem::query()->where('user_id', $this->cliente($request)->id)->delete();

        return response()->noContent();
    }

    /**
     * Fija la cantidad final de un producto (0 lo quita). Ajusta a lo que se
     * puede llevar y lo avisa.
     */
    public function fijar(Request $request, Disponibilidad $disponibilidad): JsonResponse
    {
        $cliente = $this->cliente($request);
        $datos = $request->validate([
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('activo', true)->whereNull('deleted_at')],
            'cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
        $cantidad = (int) $datos['cantidad'];

        if ($cantidad === 0) {
            CarritoItem::query()->where('user_id', $cliente->id)->where('producto_id', $datos['producto_id'])->delete();

            return response()->json($this->carrito($cliente));
        }

        $producto = Producto::query()->findOrFail((int) $datos['producto_id']);
        $precio = Precio::query()->where('producto_id', $producto->id)->where('sucursal_id', $cliente->sucursal_id)->first();

        if (! $precio instanceof Precio || $precio->precio === null) {
            return Problema::respuesta(422, 'sin-precio', $producto->nombre.' no tiene precio en tu sucursal.', extra: ['detalles' => ['producto' => $producto->id]]);
        }

        $maximo = min(max(0, $precio->existencia), $disponibilidad->maximo($cliente, $producto, contarCarrito: false));

        if ($maximo <= 0) {
            return Problema::respuesta(422, $precio->existencia <= 0 ? 'sin-existencia' : 'limite-diario',
                $precio->existencia <= 0
                    ? 'No hay existencia de '.$producto->nombre.'.'
                    : 'Ya alcanzaste el límite permitido para '.$producto->nombre.'.',
                extra: ['detalles' => ['producto' => $producto->id, 'disponible' => 0]],
            );
        }

        $final = min($cantidad, $maximo);
        CarritoItem::query()->updateOrCreate(['user_id' => $cliente->id, 'producto_id' => $producto->id], ['cantidad' => $final]);

        $carrito = $this->carrito($cliente);

        if ($final < $cantidad) {
            array_unshift($carrito['avisos'], Problema::dePedido(new ErrorDePedido(
                'cantidad-ajustada',
                'Solo puedes llevar '.$final.' de '.$producto->nombre.'; ajustamos la cantidad.',
                ['producto' => $producto->id, 'disponible' => $final],
            )));
        }

        return response()->json($carrito);
    }

    /**
     * @return array{renglones: list<array<string, mixed>>, totales: array<string, string>, avisos: list<array<string, mixed>>}
     */
    private function carrito(User $cliente): array
    {
        $cantidades = CarritoItem::query()->where('user_id', $cliente->id)->pluck('cantidad', 'producto_id')
            ->mapWithKeys(fn ($cantidad, $id) => [(int) $id => (int) $cantidad])->all();

        if ($cantidades === []) {
            return ['renglones' => [], 'totales' => Importe::totales(['subtotal' => 0, 'descuento' => 0, 'iva' => 0, 'total' => 0]), 'avisos' => []];
        }

        $revision = $this->revisar->revisar(new SolicitudPedido($cliente, $cantidades));
        $cotizacion = $this->formato->cotizacion($revision);

        return ['renglones' => $cotizacion['renglones'], 'totales' => $cotizacion['totales'], 'avisos' => $cotizacion['problemas']];
    }

    private function cliente(Request $request): User
    {
        $cliente = $request->user();
        abort_unless($cliente instanceof User, 401);

        return $cliente;
    }
}
