<?php

namespace App\Modules\Clientes\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\VendedorMeta;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vendedores: su cartera de clientes, lo que vendieron en el mes y su meta.
 * Las ventas de un vendedor son los pedidos con su nombre (los de sus
 * clientes asignados o los que capturó).
 */
final class VendedoresController extends Controller
{
    private const NO_CUENTAN = ['cancelado', 'rechazado', 'reembolsado'];

    public function index(Request $request): Response
    {
        Gate::authorize('clientes.ver');
        $usuario = $this->usuario($request);
        [$periodo, $desde, $hasta] = $this->periodo($request);

        $vendedores = $this->vendedores($request, $usuario);
        $ids = $vendedores->map(fn (User $v) => $v->id)->all();
        $ventas = $this->ventas($ids, $desde, $hasta)->keyBy('vendedor_id');
        $cartera = Cliente::query()->whereIn('vendedor_id', $ids)->groupBy('vendedor_id')->select('vendedor_id', DB::raw('COUNT(*) as clientes'))->pluck('clientes', 'vendedor_id');
        $metas = VendedorMeta::query()->whereIn('user_id', $ids)->where('periodo', $periodo)->pluck('monto', 'user_id');

        return Inertia::render('vendedores/index', [
            'periodo' => $periodo,
            'vendedores' => $vendedores->map(function (User $v) use ($ventas, $cartera, $metas) {
                $venta = (float) ($ventas->get($v->id)->ventas ?? 0);
                $meta = $metas->has($v->id) ? (float) $metas->get($v->id) : null;

                return [
                    'id' => $v->id,
                    'nombre' => $v->name,
                    'sucursal' => $v->sucursal->nombre ?? null,
                    'clientes' => (int) ($cartera->get($v->id) ?? 0),
                    'compraron' => (int) ($ventas->get($v->id)->clientes ?? 0),
                    'pedidos' => (int) ($ventas->get($v->id)->pedidos ?? 0),
                    'ventas' => round($venta, 2),
                    'meta' => $meta,
                    'avance' => $meta ? round($venta / $meta * 100, 1) : null,
                ];
            })->values(),
            'puedeEditar' => $usuario->can('clientes.editar'),
        ]);
    }

    public function show(Request $request, User $vendedor): Response
    {
        Gate::authorize('clientes.ver');
        $usuario = $this->usuario($request);
        abort_unless($this->vendedores($request, $usuario)->contains('id', $vendedor->id), 404);
        [$periodo, $desde, $hasta] = $this->periodo($request);

        $clientes = User::query()
            ->whereHas('cliente', fn (Builder $c) => $c->where('vendedor_id', $vendedor->id))
            ->with('cliente:user_id,nombre_farmacia,celular')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $ventas = Pedido::query()
            ->where('vendedor_id', $vendedor->id)
            ->whereBetween('created_at', [$desde, $hasta])
            ->whereHas('estadoPago', fn (Builder $e) => $e->whereNotIn('clave', self::NO_CUENTAN))
            ->groupBy('user_id')
            ->select('user_id', DB::raw('SUM(total) as ventas'), DB::raw('COUNT(*) as pedidos'))
            ->get()
            ->keyBy('user_id');

        $ultimas = Pedido::query()
            ->whereIn('user_id', $clientes->pluck('id'))
            ->whereHas('estadoPago', fn (Builder $e) => $e->whereNotIn('clave', self::NO_CUENTAN))
            ->groupBy('user_id')
            ->select('user_id', DB::raw('MAX(created_at) as ultima'))
            ->pluck('ultima', 'user_id');

        return Inertia::render('vendedores/show', [
            'periodo' => $periodo,
            'vendedor' => ['id' => $vendedor->id, 'nombre' => $vendedor->name, 'meta' => VendedorMeta::query()->where('user_id', $vendedor->id)->where('periodo', $periodo)->value('monto')],
            'clientes' => $clientes->map(fn (User $c) => [
                'id' => $c->id,
                'nombre' => $c->name,
                'farmacia' => $c->cliente->nombre_farmacia ?? null,
                'ventas' => round((float) ($ventas->get($c->id)->ventas ?? 0), 2),
                'pedidos' => (int) ($ventas->get($c->id)->pedidos ?? 0),
                'ultima_compra' => $ultimas->get($c->id),
            ])->sortByDesc('ventas')->values(),
            'fuera_de_cartera' => round((float) $ventas->except($clientes->pluck('id')->all())->sum('ventas'), 2),
            'puedeEditar' => $usuario->can('clientes.editar'),
        ]);
    }

    public function meta(Request $request, User $vendedor): RedirectResponse
    {
        Gate::authorize('clientes.editar');
        abort_unless($this->vendedores($request, $this->usuario($request))->contains('id', $vendedor->id), 404);
        $datos = $request->validate([
            'periodo' => ['required', 'date_format:Y-m'],
            'monto' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        if ($datos['monto'] === null || $datos['monto'] === '') {
            VendedorMeta::query()->where('user_id', $vendedor->id)->where('periodo', $datos['periodo'])->delete();
        } else {
            VendedorMeta::query()->updateOrCreate(['user_id' => $vendedor->id, 'periodo' => $datos['periodo']], ['monto' => round((float) $datos['monto'], 2)]);
        }

        $this->aviso('Meta guardada.');

        return back();
    }

    /**
     * @return Collection<int, User>
     */
    private function vendedores(Request $request, User $usuario): Collection
    {
        return SucursalDelPanel::limitar($request, $usuario->limitarASucursales(User::query()->internos()->where('activo', true)))
            ->with('sucursal:id,nombre')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => ! $u->esAdministrador() && $u->puedeOperarComoClientes())
            ->values();
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Pedido>
     */
    private function ventas(array $ids, CarbonInterface $desde, CarbonInterface $hasta): Collection
    {
        return Pedido::query()
            ->whereIn('vendedor_id', $ids)
            ->whereBetween('created_at', [$desde, $hasta])
            ->whereHas('estadoPago', fn (Builder $e) => $e->whereNotIn('clave', self::NO_CUENTAN))
            ->groupBy('vendedor_id')
            ->select('vendedor_id', DB::raw('SUM(total) as ventas'), DB::raw('COUNT(*) as pedidos'), DB::raw('COUNT(DISTINCT user_id) as clientes'))
            ->get();
    }

    /**
     * @return array{0: string, 1: CarbonInterface, 2: CarbonInterface}
     */
    private function periodo(Request $request): array
    {
        $periodo = (string) ($request->validate(['periodo' => ['nullable', 'date_format:Y-m']])['periodo'] ?? now()->format('Y-m'));
        $inicio = Carbon::createFromFormat('Y-m-d', $periodo.'-01') ?: now();

        return [$periodo, $inicio->copy()->startOfMonth(), $inicio->copy()->endOfMonth()];
    }
}
