<?php

namespace App\Modules\Pedidos\Reglas;

use App\Models\User;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Catalogo\Producto;
use App\Modules\Pedidos\Crear\ErrorDePedido;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\PedidoLinea;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Aplica las reglas de compra del panel. Las usan el carrito (cuánto más se
 * puede llevar), la cotización y la creación del pedido de las dos APIs.
 *
 * Si varias reglas tocan el mismo producto, manda la más estricta. Los
 * pedidos cancelados o rechazados no cuentan.
 */
final class ReglasDeCompra
{
    /**
     * Piezas que el cliente puede tener en el carrito de un producto, dado
     * lo que ya compró y lo demás que lleva. null = ninguna regla lo limita.
     */
    public function maximoEnCarrito(User $cliente, Producto $producto): ?int
    {
        $maximo = null;
        $carrito = null;

        foreach ($this->reglas($cliente, [TipoRegla::MaximoPiezas, TipoRegla::MaximoCompras]) as $regla) {
            if (! $this->cubre($regla, $producto->id)) {
                continue;
            }

            $carrito ??= $this->carrito($cliente);
            $grupo = $regla->sumar_productos ? null : [$producto->id];
            $otros = $regla->sumar_productos
                ? array_sum(array_diff_key($this->cubiertos($regla, $carrito), [$producto->id => true]))
                : 0;
            $restante = $regla->tipo === TipoRegla::MaximoCompras
                ? ($this->compras($cliente, $regla, $grupo) < (int) $regla->valor ? PHP_INT_MAX : 0)
                : max(0, (int) $regla->valor - $this->piezas($cliente, $regla, $grupo) - $otros);

            $maximo = min($maximo ?? PHP_INT_MAX, $restante);
        }

        return $maximo;
    }

    /**
     * Reglas que incumple un pedido con estas piezas, salvo la compra mínima
     * en pesos, que necesita el total.
     *
     * @param  array<int, int>  $cantidades  producto_id => piezas
     * @param  array<int, string>  $nombres  producto_id => nombre
     * @return list<ErrorDePedido>
     */
    public function revisar(User $cliente, array $cantidades, array $nombres): array
    {
        $problemas = [];

        foreach ($this->reglas($cliente, [TipoRegla::MaximoPiezas, TipoRegla::MaximoCompras, TipoRegla::MinimoPiezas]) as $regla) {
            $cubiertos = $this->cubiertos($regla, $cantidades);

            if ($cubiertos === []) {
                continue;
            }

            $grupos = $regla->sumar_productos
                ? [$cubiertos]
                : array_map(fn (int $id) => [$id => $cubiertos[$id]], array_keys($cubiertos));

            foreach ($grupos as $grupo) {
                $problema = $this->revisarGrupo($cliente, $regla, $grupo, $nombres);

                if ($problema !== null) {
                    $problemas[] = $problema;
                }
            }
        }

        return $problemas;
    }

    /**
     * Compra mínima con IVA que se le pide a un cliente (0 = sin mínimo).
     */
    public function compraMinima(User $cliente): float
    {
        return (float) $this->reglas($cliente, [TipoRegla::MinimoMonto])->max('valor');
    }

    public function problemaDeMinimo(User $cliente, float $total): ?ErrorDePedido
    {
        $regla = $this->reglas($cliente, [TipoRegla::MinimoMonto])->sortByDesc(fn (ReglaCompra $r) => (float) $r->valor)->first();

        if (! $regla instanceof ReglaCompra || $total >= (float) $regla->valor) {
            return null;
        }

        return new ErrorDePedido(
            'compra-minima',
            $regla->mensaje ?? 'La compra mínima es de $'.number_format((float) $regla->valor, 2).'.',
            ['minimo' => (float) $regla->valor, 'total' => $total],
        );
    }

    /**
     * La compra mínima que aplica a cualquiera, sin saber quién compra: la
     * que publica la configuración de la API legado.
     */
    public function compraMinimaGeneral(): float
    {
        return (float) ReglaCompra::query()->vigentes()
            ->where('tipo', TipoRegla::MinimoMonto)
            ->whereNull('sucursal_id')
            ->whereDoesntHave('clientes')
            ->max('valor');
    }

    /**
     * @param  non-empty-array<int, int>  $grupo
     * @param  array<int, string>  $nombres
     */
    private function revisarGrupo(User $cliente, ReglaCompra $regla, array $grupo, array $nombres): ?ErrorDePedido
    {
        $limite = (int) $regla->valor;
        $pide = array_sum($grupo);
        $ids = $regla->sumar_productos ? null : array_keys($grupo);
        $de = count($grupo) === 1 ? ' de '.($nombres[array_key_first($grupo)] ?? 'este producto') : ' de los productos de "'.$regla->nombre.'"';

        [$cumple, $disponible, $mensaje] = match ($regla->tipo) {
            TipoRegla::MinimoPiezas => [$pide >= $limite, null, "Lleva al menos {$limite} piezas{$de}."],
            TipoRegla::MaximoCompras => [
                $this->compras($cliente, $regla, $ids) < $limite, 0,
                "Solo se permiten {$limite} compras {$regla->periodo->etiqueta()}{$de}.",
            ],
            default => $this->maximoDePiezas($limite, $limite - $this->piezas($cliente, $regla, $ids), $pide, $regla, $de),
        };

        if ($cumple) {
            return null;
        }

        return new ErrorDePedido('regla-de-compra', $regla->mensaje ?? $mensaje, array_filter([
            'regla' => $regla->nombre,
            'productos' => array_keys($grupo),
            'disponible' => $disponible,
        ], fn ($valor) => $valor !== null));
    }

    /**
     * @return array{bool, int, string}
     */
    private function maximoDePiezas(int $limite, int $restante, int $pide, ReglaCompra $regla, string $de): array
    {
        $restante = max(0, $restante);

        return [
            $pide <= $restante,
            $restante,
            "Solo se permiten {$limite} piezas {$regla->periodo->etiqueta()}{$de}.".($restante < $limite ? " Puedes llevar {$restante}." : ''),
        ];
    }

    /**
     * @param  list<TipoRegla>  $tipos
     * @return Collection<int, ReglaCompra>
     */
    private function reglas(User $cliente, array $tipos): Collection
    {
        return ReglaCompra::query()->vigentes()
            ->whereIn('tipo', $tipos)
            ->where(fn (Builder $q) => $q->whereNull('sucursal_id')->orWhere('sucursal_id', $cliente->sucursal_id))
            ->where(fn (Builder $q) => $q->whereDoesntHave('clientes')
                ->orWhereHas('clientes', fn (Builder $c) => $c->whereKey($cliente->id)))
            ->with('productos:id')
            ->orderBy('id')
            ->get();
    }

    private function cubre(ReglaCompra $regla, int $producto): bool
    {
        return $regla->productos->isEmpty() || $regla->productos->contains('id', $producto);
    }

    /**
     * @param  array<int, int>  $cantidades
     * @return array<int, int>
     */
    private function cubiertos(ReglaCompra $regla, array $cantidades): array
    {
        return array_filter($cantidades, fn (int $id) => $this->cubre($regla, $id), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return array<int, int>
     */
    private function carrito(User $cliente): array
    {
        /** @var array<int, int> */
        return CarritoItem::query()->where('user_id', $cliente->id)->pluck('cantidad', 'producto_id')->all();
    }

    /**
     * @param  list<int>|null  $productos  null = todos los de la regla
     */
    private function piezas(User $cliente, ReglaCompra $regla, ?array $productos): int
    {
        $desde = $regla->periodo->desde();

        return $desde === null ? 0 : (int) $this->lineas($cliente, $regla, $desde, $productos)->sum('cantidad');
    }

    /**
     * @param  list<int>|null  $productos  null = todos los de la regla
     */
    private function compras(User $cliente, ReglaCompra $regla, ?array $productos): int
    {
        $desde = $regla->periodo->desde();

        return $desde === null ? 0 : $this->lineas($cliente, $regla, $desde, $productos)->distinct()->count('pedido_id');
    }

    /**
     * @param  list<int>|null  $productos
     * @return Builder<PedidoLinea>
     */
    private function lineas(User $cliente, ReglaCompra $regla, CarbonImmutable $desde, ?array $productos): Builder
    {
        $productos ??= $regla->productos->isEmpty() ? null : $regla->productos->modelKeys();

        return PedidoLinea::query()
            ->when($productos !== null, fn (Builder $q) => $q->whereIn('producto_id', $productos))
            ->whereHas('pedido', fn ($pedido) => $pedido
                ->where('user_id', $cliente->id)
                ->where('created_at', '>=', $desde)
                ->whereHas('estadoPago', fn ($estado) => $estado->whereNotIn('clave', EstadoPago::SIN_COMPRA)));
    }
}
