<?php

namespace App\Modules\Precios;

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Clientes\Cliente;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\Auth;

/**
 * Precio especial del cliente que atiende la petición. Se registra como
 * servicio por petición: recuerda la lista y sus precios mientras dura.
 */
final class ListasDePrecios
{
    /** @var array<int, int|null> lista por usuario */
    private array $listas = [];

    /** @var array<int, array<int, string>> precio por producto, por lista */
    private array $precios = [];

    /**
     * Precio de lista para el cliente en sesión, o null si usa el normal.
     */
    public function precio(Producto $producto, ?User $cliente = null): ?float
    {
        $cliente ??= Auth::user() instanceof User ? Auth::user() : null;
        $lista = $cliente ? $this->listaDe($cliente) : null;

        if ($lista === null) {
            return null;
        }

        $this->precios[$lista] ??= ListaPrecioProducto::query()
            ->where('lista_precio_id', $lista)
            ->pluck('precio', 'producto_id')
            ->all();

        $precio = $this->precios[$lista][$producto->id] ?? null;

        return $precio === null ? null : (float) $precio;
    }

    public function listaDe(User $cliente): ?int
    {
        if (array_key_exists($cliente->id, $this->listas)) {
            return $this->listas[$cliente->id];
        }

        $lista = null;

        if ($cliente->esCliente()) {
            $ficha = Cliente::query()->with('ruta:id,lista_precio_id')->where('user_id', $cliente->id)->first(['user_id', 'ruta_id', 'lista_precio_id']);
            $candidatas = array_filter([
                $ficha?->lista_precio_id,
                $ficha?->ruta?->lista_precio_id,
                $cliente->sucursal_id ? Sucursal::query()->whereKey($cliente->sucursal_id)->value('lista_precio_id') : null,
            ]);
            $activas = $candidatas === [] ? [] : ListaPrecio::query()->whereIn('id', $candidatas)->where('activa', true)->pluck('id')->all();

            foreach ($candidatas as $candidata) {
                if (in_array($candidata, $activas, true)) {
                    $lista = (int) $candidata;
                    break;
                }
            }
        }

        return $this->listas[$cliente->id] = $lista;
    }
}
