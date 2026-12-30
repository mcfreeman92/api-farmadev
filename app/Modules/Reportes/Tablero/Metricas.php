<?php

namespace App\Modules\Reportes\Tablero;

use App\Models\User;
use App\Modules\Clientes\Cliente;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\PedidoLinea;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Números del tablero para un periodo. Cuentan como venta los pedidos que
 * no se cancelaron, rechazaron ni reembolsaron.
 */
final class Metricas
{
    private const NO_CUENTAN = ['cancelado', 'rechazado', 'reembolsado'];

    /**
     * @return array<string, mixed>
     */
    public function calcular(User $usuario, ?int $sucursal, CarbonInterface $desde, CarbonInterface $hasta, bool $conGanancia): array
    {
        $dias = (int) $desde->diffInDays($hasta) + 1;
        $antesHasta = $desde->copy()->subDay();
        $antesDesde = $antesHasta->copy()->subDays($dias - 1);

        $actual = $this->resumen($usuario, $sucursal, $desde, $hasta);
        $anterior = $this->resumen($usuario, $sucursal, $antesDesde, $antesHasta);

        return [
            'periodo' => ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(), 'dias' => $dias],
            'resumen' => [
                'ventas' => $actual['ventas'],
                'pedidos' => $actual['pedidos'],
                'ticket' => $actual['pedidos'] > 0 ? round($actual['ventas'] / $actual['pedidos'], 2) : 0,
                'clientes_compraron' => $actual['clientes'],
                'clientes_nuevos' => $this->clientesNuevos($usuario, $sucursal, $desde, $hasta),
                'ganancia' => $conGanancia ? $this->ganancia($usuario, $sucursal, $desde, $hasta) : null,
            ],
            'cambio' => [
                'ventas' => $this->cambio($actual['ventas'], $anterior['ventas']),
                'pedidos' => $this->cambio($actual['pedidos'], $anterior['pedidos']),
            ],
            'por_dia' => $this->porDia($usuario, $sucursal, $desde, $hasta),
            'por_sucursal' => $sucursal === null ? $this->porSucursal($usuario, $desde, $hasta) : [],
            'top_productos' => $this->topProductos($usuario, $sucursal, $desde, $hasta),
            'estados_envio' => $this->estadosEnvio($usuario, $sucursal, $desde, $hasta),
        ];
    }

    /**
     * @return Builder<Pedido>
     */
    private function pedidos(User $usuario, ?int $sucursal, CarbonInterface $desde, CarbonInterface $hasta): Builder
    {
        return $usuario->limitarPedidos(Pedido::query(), 'pedidos.sucursal_id')
            ->when($sucursal !== null, fn (Builder $q) => $q->where('pedidos.sucursal_id', $sucursal))
            ->whereBetween('pedidos.created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->whereHas('estadoPago', fn (Builder $e) => $e->whereNotIn('clave', self::NO_CUENTAN));
    }

    /**
     * @return array{ventas: float, pedidos: int, clientes: int}
     */
    private function resumen(User $usuario, ?int $sucursal, CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $fila = $this->pedidos($usuario, $sucursal, $desde, $hasta)
            ->selectRaw('COALESCE(SUM(total), 0) as ventas, COUNT(*) as pedidos, COUNT(DISTINCT user_id) as clientes')
            ->toBase()
            ->first();

        return [
            'ventas' => round((float) ($fila->ventas ?? 0), 2),
            'pedidos' => (int) ($fila->pedidos ?? 0),
            'clientes' => (int) ($fila->clientes ?? 0),
        ];
    }

    private function clientesNuevos(User $usuario, ?int $sucursal, CarbonInterface $desde, CarbonInterface $hasta): int
    {
        return Cliente::query()
            ->whereBetween('created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->whereHas('user', fn (Builder $u) => $usuario->limitarClientes($u)->when($sucursal !== null, fn (Builder $w) => $w->where('sucursal_id', $sucursal)))
            ->count();
    }

    private function ganancia(User $usuario, ?int $sucursal, CarbonInterface $desde, CarbonInterface $hasta): ?float
    {
        $ids = $this->pedidos($usuario, $sucursal, $desde, $hasta)->select('pedidos.id');

        $fila = PedidoLinea::query()
            ->whereIn('pedido_id', $ids)
            ->whereNotNull('costo_unitario')
            ->selectRaw('COALESCE(SUM(total - iva - costo_unitario * cantidad), 0) as ganancia, COUNT(*) as lineas')
            ->toBase()
            ->first();

        return (int) ($fila->lineas ?? 0) === 0 ? null : round((float) $fila->ganancia, 2);
    }

    /**
     * @return list<array{fecha: string, ventas: float, pedidos: int}>
     */
    private function porDia(User $usuario, ?int $sucursal, CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $zona = (string) config('app.timezone');
        $filas = [];

        $this->pedidos($usuario, $sucursal, $desde, $hasta)
            ->select(['total', 'created_at'])
            ->orderBy('id')
            ->chunk(1000, function ($pedidos) use (&$filas, $zona) {
                foreach ($pedidos as $pedido) {
                    $dia = $pedido->created_at?->timezone($zona)->toDateString() ?? '';
                    $filas[$dia] ??= ['ventas' => 0.0, 'pedidos' => 0];
                    $filas[$dia]['ventas'] += (float) $pedido->total;
                    $filas[$dia]['pedidos']++;
                }
            });

        $serie = [];

        foreach (CarbonPeriod::create($desde->toDateString(), $hasta->toDateString()) as $dia) {
            $clave = $dia->toDateString();
            $serie[] = ['fecha' => $clave, 'ventas' => round($filas[$clave]['ventas'] ?? 0, 2), 'pedidos' => $filas[$clave]['pedidos'] ?? 0];
        }

        return $serie;
    }

    /**
     * @return list<array{sucursal: string, ventas: float, pedidos: int}>
     */
    private function porSucursal(User $usuario, CarbonInterface $desde, CarbonInterface $hasta): array
    {
        return array_values($this->pedidos($usuario, null, $desde, $hasta)
            ->join('sucursales', 'sucursales.id', '=', 'pedidos.sucursal_id')
            ->groupBy('sucursales.id', 'sucursales.nombre')
            ->orderByDesc(DB::raw('SUM(pedidos.total)'))
            ->selectRaw('sucursales.nombre as sucursal, SUM(pedidos.total) as ventas, COUNT(*) as pedidos')
            ->toBase()
            ->get()
            ->map(fn ($f) => ['sucursal' => (string) $f->sucursal, 'ventas' => round((float) $f->ventas, 2), 'pedidos' => (int) $f->pedidos])
            ->all());
    }

    /**
     * @return list<array{producto: string, sku: string, piezas: int, ventas: float}>
     */
    private function topProductos(User $usuario, ?int $sucursal, CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $ids = $this->pedidos($usuario, $sucursal, $desde, $hasta)->select('pedidos.id');

        return array_values(PedidoLinea::query()
            ->whereIn('pedido_id', $ids)
            ->groupBy('sku', 'nombre')
            ->orderByDesc(DB::raw('SUM(total)'))
            ->limit(10)
            ->selectRaw('sku, nombre, SUM(cantidad) as piezas, SUM(total) as ventas')
            ->toBase()
            ->get()
            ->map(fn ($f) => ['producto' => (string) $f->nombre, 'sku' => (string) $f->sku, 'piezas' => (int) $f->piezas, 'ventas' => round((float) $f->ventas, 2)])
            ->all());
    }

    /**
     * @return list<array{clave: string, nombre: string, pedidos: int}>
     */
    private function estadosEnvio(User $usuario, ?int $sucursal, CarbonInterface $desde, CarbonInterface $hasta): array
    {
        return array_values($this->pedidos($usuario, $sucursal, $desde, $hasta)
            ->join('estados_envio', 'estados_envio.id', '=', 'pedidos.estado_envio_id')
            ->groupBy('estados_envio.clave', 'estados_envio.nombre', 'estados_envio.orden')
            ->orderBy('estados_envio.orden')
            ->selectRaw('estados_envio.clave as clave, estados_envio.nombre as nombre, COUNT(*) as pedidos')
            ->toBase()
            ->get()
            ->map(fn ($f) => ['clave' => (string) $f->clave, 'nombre' => (string) $f->nombre, 'pedidos' => (int) $f->pedidos])
            ->all());
    }

    private function cambio(float|int $actual, float|int $anterior): ?float
    {
        return $anterior == 0 ? null : round(($actual - $anterior) / $anterior * 100, 1);
    }
}
