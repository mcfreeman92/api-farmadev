<?php

namespace App\Modules\Clientes\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Carrito\CarritoAviso;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Clientes\ActividadCliente;
use App\Modules\Clientes\Notificaciones\CarritoPendiente;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\PedidoLinea;
use App\Modules\Precios\Precio;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seguimiento de clientes: quién está conectado, carritos abandonados y
 * clientes que dejaron de comprar.
 */
final class SeguimientoController extends Controller
{
    /** Horas sin tocar el carrito para considerarlo abandonado. */
    public const HORAS_ABANDONO = 4;

    private const NO_CUENTAN = ['cancelado', 'rechazado', 'reembolsado'];

    public function enLinea(Request $request): Response
    {
        Gate::authorize('clientes.ver');
        $usuario = $this->usuario($request);
        $desde = now()->subDay();

        $actividad = ActividadCliente::query()
            ->with('user:id,name,email,sucursal_id', 'user.sucursal:id,nombre')
            ->whereHas('user', fn (Builder $u) => SucursalDelPanel::limitar($request, $usuario->limitarASucursales($u)))
            ->where('visto_en', '>=', $desde)
            ->orderByDesc('visto_en')
            ->limit(200)
            ->get();

        $carritos = $this->carritosDe($actividad->map(fn (ActividadCliente $a) => $a->user_id)->all());
        $limite = now()->subMinutes(ActividadCliente::MINUTOS_CONECTADO);

        return Inertia::render('clientes/en-linea', [
            'clientes' => $actividad->map(fn (ActividadCliente $a) => [
                'id' => $a->user_id,
                'nombre' => $a->user->name ?? '',
                'correo' => $a->user->email ?? '',
                'sucursal' => $a->user?->sucursal?->nombre,
                'plataforma' => $a->plataforma,
                'pantalla' => $a->pantalla,
                'visto_en' => $a->visto_en->toIso8601String(),
                'conectado' => $a->visto_en->greaterThanOrEqualTo($limite),
                'carrito' => $carritos[$a->user_id] ?? null,
            ])->values(),
            'minutos' => ActividadCliente::MINUTOS_CONECTADO,
        ]);
    }

    public function carritos(Request $request): Response
    {
        Gate::authorize('clientes.ver');
        $usuario = $this->usuario($request);
        $limite = now()->subHours(self::HORAS_ABANDONO);

        $filas = CarritoItem::query()
            ->select('user_id', DB::raw('MAX(updated_at) as ultimo'), DB::raw('SUM(cantidad) as piezas'), DB::raw('COUNT(*) as renglones'))
            ->whereHas('user', fn (Builder $u) => SucursalDelPanel::limitar($request, $usuario->limitarASucursales($u))->where('activo', true))
            ->groupBy('user_id')
            ->havingRaw('MAX(updated_at) <= ?', [$limite])
            ->orderByDesc('ultimo')
            ->toBase()
            ->paginate(25)
            ->withQueryString();

        $ids = array_map(fn (object $f) => (int) ($f->user_id ?? 0), $filas->items());
        $usuarios = User::query()->with(['cliente:user_id,celular,nombre_farmacia', 'sucursal:id,nombre'])->whereIn('id', $ids)->get()->keyBy('id');
        $carritos = $this->carritosDe($ids);
        $avisos = CarritoAviso::query()->whereIn('user_id', $ids)->select('user_id', DB::raw('MAX(created_at) as ultimo'))->groupBy('user_id')->pluck('ultimo', 'user_id');

        return Inertia::render('clientes/carritos', [
            'carritos' => $filas->through(function ($fila) use ($usuarios, $carritos, $avisos) {
                $cliente = $usuarios->get((int) $fila->user_id);

                return [
                    'id' => (int) $fila->user_id,
                    'nombre' => $cliente->name ?? '',
                    'correo' => $cliente->email ?? '',
                    'farmacia' => $cliente?->cliente?->nombre_farmacia,
                    'celular' => $cliente?->cliente?->celular,
                    'sucursal' => $cliente?->sucursal?->nombre,
                    'ultimo_cambio' => (string) $fila->ultimo,
                    'piezas' => (int) $fila->piezas,
                    'importe' => $carritos[(int) $fila->user_id]['importe'] ?? 0,
                    'ultimo_aviso' => $avisos->get((int) $fila->user_id),
                ];
            }),
            'horas' => self::HORAS_ABANDONO,
            'puedeAvisar' => $usuario->can('clientes.editar'),
        ]);
    }

    public function avisarCarrito(Request $request, User $cliente): RedirectResponse
    {
        Gate::authorize('clientes.editar');
        $usuario = $this->usuario($request);
        abort_unless($cliente->esCliente() && $usuario->alcanzaSucursal($cliente->sucursal_id), 404);
        $canal = $request->validate(['canal' => ['required', Rule::in(['correo', 'whatsapp'])]])['canal'];

        if ($canal === 'correo') {
            $cliente->notify(new CarritoPendiente((int) CarritoItem::query()->where('user_id', $cliente->id)->sum('cantidad')));
            $this->aviso('Recordatorio enviado a '.$cliente->email.'.');
        }

        CarritoAviso::query()->create(['user_id' => $cliente->id, 'canal' => $canal, 'enviado_por' => $usuario->id]);

        return back();
    }

    public function inactivos(Request $request): Response
    {
        Gate::authorize('clientes.ver');
        $usuario = $this->usuario($request);
        $dias = (int) ($request->validate(['dias' => ['nullable', Rule::in(['30', '60', '90', '180'])]])['dias'] ?? 60);
        $limite = now()->subDays($dias);

        $ultimos = Pedido::query()
            ->select('user_id', DB::raw('MAX(created_at) as ultima'), DB::raw('COUNT(*) as pedidos'), DB::raw('AVG(total) as ticket'))
            ->whereHas('estadoPago', fn (Builder $e) => $e->whereNotIn('clave', self::NO_CUENTAN))
            ->whereHas('user', fn (Builder $u) => SucursalDelPanel::limitar($request, $usuario->limitarASucursales($u))->where('activo', true))
            ->groupBy('user_id')
            ->havingRaw('MAX(created_at) < ?', [$limite])
            ->orderByDesc('pedidos')
            ->toBase()
            ->paginate(25)
            ->withQueryString();

        $ids = array_map(fn (object $f) => (int) ($f->user_id ?? 0), $ultimos->items());
        $usuarios = User::query()->with(['cliente:user_id,celular,nombre_farmacia', 'sucursal:id,nombre'])->whereIn('id', $ids)->get()->keyBy('id');
        $sugerencias = $this->masComprados($ids);

        return Inertia::render('clientes/inactivos', [
            'clientes' => $ultimos->through(function ($fila) use ($usuarios, $sugerencias) {
                $cliente = $usuarios->get((int) $fila->user_id);

                return [
                    'id' => (int) $fila->user_id,
                    'nombre' => $cliente->name ?? '',
                    'correo' => $cliente->email ?? '',
                    'farmacia' => $cliente?->cliente?->nombre_farmacia,
                    'celular' => $cliente?->cliente?->celular,
                    'sucursal' => $cliente?->sucursal?->nombre,
                    'ultima_compra' => (string) $fila->ultima,
                    'pedidos' => (int) $fila->pedidos,
                    'ticket' => round((float) $fila->ticket, 2),
                    'sugerencia' => $sugerencias[(int) $fila->user_id] ?? [],
                ];
            }),
            'dias' => $dias,
        ]);
    }

    /**
     * Piezas e importe aproximado (precio de lista de su sucursal) del carrito
     * de cada cliente.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{piezas: int, importe: float}>
     */
    private function carritosDe(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $resultado = [];

        CarritoItem::query()
            ->whereIn('carrito_items.user_id', $ids)
            ->join('users', 'users.id', '=', 'carrito_items.user_id')
            ->leftJoin((new Precio)->getTable().' as ps', fn ($j) => $j->on('ps.producto_id', '=', 'carrito_items.producto_id')->on('ps.sucursal_id', '=', 'users.sucursal_id'))
            ->groupBy('carrito_items.user_id')
            ->selectRaw('carrito_items.user_id as user_id, SUM(carrito_items.cantidad) as piezas, SUM(carrito_items.cantidad * COALESCE(ps.precio, 0)) as importe')
            ->toBase()
            ->get()
            ->each(function ($f) use (&$resultado) {
                $resultado[(int) $f->user_id] = ['piezas' => (int) $f->piezas, 'importe' => round((float) $f->importe, 2)];
            });

        return $resultado;
    }

    /**
     * Los tres productos que más compró cada cliente: la sugerencia de
     * recompra.
     *
     * @param  array<int, int>  $ids
     * @return array<int, list<string>>
     */
    private function masComprados(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $sugerencias = [];

        PedidoLinea::query()
            ->join('pedidos', 'pedidos.id', '=', 'pedido_lineas.pedido_id')
            ->whereIn('pedidos.user_id', $ids)
            ->groupBy('pedidos.user_id', 'pedido_lineas.nombre')
            ->selectRaw('pedidos.user_id as user_id, pedido_lineas.nombre as nombre, SUM(pedido_lineas.cantidad) as piezas')
            ->orderByDesc('piezas')
            ->toBase()
            ->get()
            ->each(function ($f) use (&$sugerencias) {
                $lista = $sugerencias[(int) $f->user_id] ?? [];

                if (count($lista) < 3) {
                    $lista[] = (string) $f->nombre;
                }

                $sugerencias[(int) $f->user_id] = $lista;
            });

        return $sugerencias;
    }
}
