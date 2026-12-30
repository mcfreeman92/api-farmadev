<?php

namespace App\Modules\Carrito;

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\PedidoLinea;
use App\Modules\Pedidos\Reglas\ReglasDeCompra;
use App\Modules\Precios\Precio;

/**
 * Cuánto puede comprar un cliente de un producto hoy.
 *
 * Regla 6: la venta máxima diaria cuenta lo comprado hoy (hora de la
 * instalación) más lo que ya está en el carrito; 0 es sin límite. Regla 9:
 * no se aparta existencia, solo se revisa que haya. Las reglas de compra del
 * panel se suman a ese límite y manda el más estricto.
 */
final class Disponibilidad
{
    public function __construct(private readonly ReglasDeCompra $reglas) {}

    public function existencia(Producto $producto, int $sucursalId): int
    {
        return (int) Precio::query()
            ->where('producto_id', $producto->id)
            ->where('sucursal_id', $sucursalId)
            ->value('existencia');
    }

    public function compradoHoy(User $cliente, Producto $producto): int
    {
        return (int) PedidoLinea::query()
            ->where('producto_id', $producto->id)
            ->whereHas('pedido', fn ($pedido) => $pedido
                ->where('user_id', $cliente->id)
                ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
                ->whereHas('estadoPago', fn ($estado) => $estado->whereNotIn('clave', EstadoPago::SIN_COMPRA)))
            ->sum('cantidad');
    }

    public function enCarrito(User $cliente, Producto $producto): int
    {
        return (int) CarritoItem::query()
            ->where('user_id', $cliente->id)
            ->where('producto_id', $producto->id)
            ->value('cantidad');
    }

    /**
     * Piezas que aún puede llevar, con las reglas de compra incluidas. Con $contarCarrito en false calcula el
     * máximo total que puede tener en el carrito (al editar una cantidad).
     */
    public function maximo(User $cliente, Producto $producto, bool $contarCarrito = true): int
    {
        $maximo = $this->maximoDelProducto($cliente, $producto, $contarCarrito);
        $deReglas = $this->reglas->maximoEnCarrito($cliente, $producto);

        if ($deReglas === null) {
            return $maximo;
        }

        return max(0, min($maximo, $deReglas - ($contarCarrito ? $this->enCarrito($cliente, $producto) : 0)));
    }

    /**
     * Lo mismo, solo con la existencia y la venta máxima diaria del producto.
     */
    public function maximoDelProducto(User $cliente, Producto $producto, bool $contarCarrito = true): int
    {
        $existencia = max(0, $this->existencia($producto, (int) $cliente->sucursal_id));

        if ($producto->venta_maxima_diaria <= 0) {
            return $existencia;
        }

        $usado = $this->compradoHoy($cliente, $producto) + ($contarCarrito ? $this->enCarrito($cliente, $producto) : 0);

        return max(0, min($existencia, $producto->venta_maxima_diaria - $usado));
    }
}
