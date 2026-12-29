<?php

namespace App\Modules\Carrito;

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Pedidos\PedidoLinea;
use App\Modules\Precios\Precio;

/**
 * Cuánto puede comprar un cliente de un producto hoy.
 *
 * Regla 6: la venta máxima diaria cuenta lo comprado hoy (hora de la
 * instalación) más lo que ya está en el carrito; 0 es sin límite. Regla 9:
 * no se aparta existencia, solo se revisa que haya.
 */
final class Disponibilidad
{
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
                ->whereHas('estadoPago', fn ($estado) => $estado->whereNotIn('clave', ['cancelado', 'rechazado'])))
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
     * Piezas que aún puede llevar. Con $contarCarrito en false calcula el
     * máximo total que puede tener en el carrito (al editar una cantidad).
     */
    public function maximo(User $cliente, Producto $producto, bool $contarCarrito = true): int
    {
        $existencia = max(0, $this->existencia($producto, (int) $cliente->sucursal_id));

        if ($producto->venta_maxima_diaria <= 0) {
            return $existencia;
        }

        $usado = $this->compradoHoy($cliente, $producto) + ($contarCarrito ? $this->enCarrito($cliente, $producto) : 0);

        return max(0, min($existencia, $producto->venta_maxima_diaria - $usado));
    }
}
