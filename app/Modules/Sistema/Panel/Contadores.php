<?php

namespace App\Modules\Sistema\Panel;

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Pedidos\EstadoEnvio;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\SolicitudFactura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Números de las insignias del menú: pedidos por surtir, registros por
 * aprobar, productos sin existencia y facturas por emitir. Se guardan un minuto
 * por sucursal, o por persona si solo ve a sus clientes.
 */
final class Contadores
{
    /**
     * @return array<string, int>
     */
    public function de(User $usuario, ?int $sucursal): array
    {
        $clave = $usuario->soloSuCartera() ? 'cartera.'.$usuario->id : ($sucursal ?? 'todas');

        /** @var array<string, int> */
        return Cache::remember('panel.contadores.'.$clave, 60, fn () => [
            'pedidos' => $usuario->limitarPedidos(Pedido::query())
                ->when($sucursal !== null, fn (Builder $q) => $q->where('sucursal_id', $sucursal))
                ->whereHas('estadoEnvio', fn (Builder $q) => $q->where('clave', EstadoEnvio::PENDIENTE))
                ->whereHas('estadoPago', fn (Builder $q) => $q->whereNotIn('clave', ['cancelado', 'rechazado', 'reembolsado']))
                ->count(),
            'solicitudes_acceso' => Cliente::query()
                ->where('estado', EstadoCliente::Pendiente)
                ->whereHas('user', fn (Builder $u) => $usuario->limitarClientes($u)->when($sucursal !== null, fn (Builder $w) => $w->where('sucursal_id', $sucursal)))
                ->count(),
            'sin_stock' => Producto::query()
                ->where('activo', true)
                ->whereHas('precios', fn (Builder $q) => $q
                    ->whereNotNull('precio')
                    ->where('existencia', '<=', 0)
                    ->when($sucursal !== null, fn (Builder $p) => $p->where('sucursal_id', $sucursal)))
                ->count(),
            'facturas' => SolicitudFactura::query()
                ->where('estado', 'pendiente')
                ->when($sucursal !== null, fn (Builder $q) => $q->where('sucursal_id', $sucursal))
                ->count(),
        ]);
    }
}
