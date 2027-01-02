<?php

namespace App\Modules\Clientes\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\Cuentas\ClientesQueAtiende;
use App\Modules\Clientes\Cuentas\GestionaCuentas;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Clientes\VendedorMeta;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sistema\Acceso\RolFijo;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Asistentes de compra: sus cuentas, los clientes que atienden, lo que
 * vendieron en el mes y su meta. Sus ventas son los pedidos con su nombre
 * (los de sus clientes asignados o los que capturó).
 *
 * También salen, sin poder editarles la cuenta, quienes atienden clientes con
 * un rol editable: esos son usuarios internos.
 */
final class AsistentesCompraController extends Controller
{
    use GestionaCuentas;

    private const NO_CUENTAN = ['cancelado', 'rechazado', 'reembolsado'];

    public function index(Request $request): Response
    {
        Gate::authorize('asistentes_compra.ver');
        $usuario = $this->usuario($request);
        [$periodo, $desde, $hasta] = $this->periodo($request);

        $asistentes = $this->quienesAtienden($request)->with(['sucursal:id,nombre', 'roles'])->orderByDesc('activo')->orderBy('name')->get();
        $ids = $asistentes->map(fn (User $v) => $v->id)->all();
        $ventas = $this->ventas($ids, $desde, $hasta)->keyBy('vendedor_id');
        $cartera = Cliente::query()->whereIn('vendedor_id', $ids)->groupBy('vendedor_id')->select('vendedor_id', DB::raw('COUNT(*) as clientes'))->pluck('clientes', 'vendedor_id');
        $metas = VendedorMeta::query()->whereIn('user_id', $ids)->where('periodo', $periodo)->pluck('monto', 'user_id');

        return Inertia::render('asistentes-compra/index', [
            'periodo' => $periodo,
            'asistentes' => $asistentes->map(function (User $v) use ($ventas, $cartera, $metas) {
                $venta = (float) ($ventas->get($v->id)->ventas ?? 0);
                $meta = $metas->has($v->id) ? (float) $metas->get($v->id) : null;

                return [
                    'id' => $v->id,
                    'nombre' => $v->name,
                    'correo' => $v->email,
                    'sucursal' => $v->sucursal->nombre ?? null,
                    'activo' => $v->activo,
                    'gestionable' => $v->hasRole(RolFijo::AsistenteDeCompra->value),
                    'clientes' => (int) ($cartera->get($v->id) ?? 0),
                    'compraron' => (int) ($ventas->get($v->id)->clientes ?? 0),
                    'pedidos' => (int) ($ventas->get($v->id)->pedidos ?? 0),
                    'ventas' => round($venta, 2),
                    'meta' => $meta,
                    'avance' => $meta ? round($venta / $meta * 100, 1) : null,
                ];
            })->values(),
            'puede' => [
                'crear' => $usuario->can('asistentes_compra.crear'),
                'editar' => $usuario->can('asistentes_compra.editar'),
                'eliminar' => $usuario->can('asistentes_compra.eliminar'),
            ],
        ]);
    }

    public function show(Request $request, User $asistente, ClientesQueAtiende $atiende): Response
    {
        Gate::authorize('asistentes_compra.ver');
        $usuario = $this->usuario($request);
        abort_unless($this->quienesAtienden($request)->whereKey($asistente->id)->exists(), 404);
        [$periodo, $desde, $hasta] = $this->periodo($request);

        $clientes = User::query()
            ->whereHas('cliente', fn (Builder $c) => $c->where('vendedor_id', $asistente->id))
            ->with('cliente:user_id,nombre_farmacia,celular')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $atendibles = $atiende($asistente)->pluck('id')->flip();

        $ventas = Pedido::query()
            ->where('vendedor_id', $asistente->id)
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

        return Inertia::render('asistentes-compra/show', [
            'periodo' => $periodo,
            'asistente' => ['id' => $asistente->id, 'nombre' => $asistente->name, 'meta' => VendedorMeta::query()->where('user_id', $asistente->id)->where('periodo', $periodo)->value('monto')],
            'clientes' => $clientes->map(fn (User $c) => [
                'id' => $c->id,
                'nombre' => $c->name,
                'farmacia' => $c->cliente->nombre_farmacia ?? null,
                'ventas' => round((float) ($ventas->get($c->id)->ventas ?? 0), 2),
                'pedidos' => (int) ($ventas->get($c->id)->pedidos ?? 0),
                'ultima_compra' => $ultimas->get($c->id),
                'atendible' => $atendibles->has($c->id),
            ])->sortByDesc('ventas')->values(),
            'fuera_de_cartera' => round((float) $ventas->except($clientes->pluck('id')->all())->sum('ventas'), 2),
            'puedeEditar' => $usuario->can('asistentes_compra.editar'),
        ]);
    }

    public function meta(Request $request, User $asistente): RedirectResponse
    {
        Gate::authorize('asistentes_compra.editar');
        abort_unless($this->quienesAtienden($request)->whereKey($asistente->id)->exists(), 404);
        $datos = $request->validate([
            'periodo' => ['required', 'date_format:Y-m'],
            'monto' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        if ($datos['monto'] === null || $datos['monto'] === '') {
            VendedorMeta::query()->where('user_id', $asistente->id)->where('periodo', $datos['periodo'])->delete();
        } else {
            VendedorMeta::query()->updateOrCreate(['user_id' => $asistente->id, 'periodo' => $datos['periodo']], ['monto' => round((float) $datos['monto'], 2)]);
        }

        $this->aviso('Meta guardada.');

        return back();
    }

    public function create(Request $request): Response
    {
        Gate::authorize('asistentes_compra.crear');

        return Inertia::render('asistentes-compra/form', $this->datosDelFormulario($request, null));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('asistentes_compra.crear');
        $asistente = $this->guardarCuenta($request, null);
        $this->aviso('Asistente creado. Ahora asígnale sus clientes.');

        return to_route('asistentes-compra.show', $asistente);
    }

    public function edit(Request $request, User $asistente): Response
    {
        Gate::authorize('asistentes_compra.editar');
        $this->asegurarCuenta($request, $asistente);

        return Inertia::render('asistentes-compra/form', $this->datosDelFormulario($request, $asistente));
    }

    public function update(Request $request, User $asistente): RedirectResponse
    {
        Gate::authorize('asistentes_compra.editar');
        $this->asegurarCuenta($request, $asistente);
        $this->guardarCuenta($request, $asistente);
        $this->aviso('Asistente guardado.');

        return to_route('asistentes-compra.show', $asistente);
    }

    public function cambiarEstado(Request $request, User $asistente): RedirectResponse
    {
        Gate::authorize('asistentes_compra.eliminar');
        $this->asegurarCuenta($request, $asistente);
        $this->alternarCuenta($asistente);
        $this->aviso($asistente->activo ? 'Asistente activado.' : 'Asistente desactivado.');

        return back();
    }

    public function buscarClientes(Request $request, User $asistente): JsonResponse
    {
        Gate::authorize('asistentes_compra.editar');
        abort_unless($this->quienesAtienden($request)->whereKey($asistente->id)->exists(), 404);
        $q = $request->string('q')->trim()->value();

        return response()->json($this->asignables($request, $asistente)
            ->whereHas('cliente', fn (Builder $c) => $c->where(fn (Builder $w) => $w->whereNull('vendedor_id')->orWhere('vendedor_id', '!=', $asistente->id)))
            ->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")
                ->orWhereHas('cliente', fn (Builder $c) => $c->where('nombre_farmacia', 'like', "%{$q}%")->orWhere('numero', 'like', "%{$q}%")))
            ->with('cliente.vendedor:id,name')
            ->orderBy('name')
            ->limit(15)
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'nombre' => $u->name,
                'detalle' => implode(' · ', array_filter([
                    $u->cliente?->nombre_farmacia,
                    $u->cliente?->vendedor !== null ? 'Lo atiende '.$u->cliente->vendedor->name : null,
                ])),
            ]));
    }

    /**
     * Un cliente tiene un solo asistente: asignarlo se lo quita al anterior.
     */
    public function asignar(Request $request, User $asistente): RedirectResponse
    {
        Gate::authorize('asistentes_compra.editar');
        abort_unless($this->quienesAtienden($request)->whereKey($asistente->id)->exists(), 404);
        $datos = $request->validate([
            'clientes' => ['required', 'array', 'max:200'],
            'clientes.*' => ['integer', 'distinct'],
        ]);
        $clientes = $this->asignables($request, $asistente)->whereKey($datos['clientes'])->with('cliente')->get();

        if ($clientes->count() !== count($datos['clientes'])) {
            throw ValidationException::withMessages(['clientes' => 'Solo puedes asignar clientes activos y aprobados de su sucursal.']);
        }

        DB::transaction(fn () => $clientes->each(fn (User $c) => $c->cliente?->update(['vendedor_id' => $asistente->id])));
        $this->aviso($clientes->count() === 1 ? 'Cliente asignado.' : "{$clientes->count()} clientes asignados.");

        return back();
    }

    public function quitar(Request $request, User $asistente, User $cliente): RedirectResponse
    {
        Gate::authorize('asistentes_compra.editar');
        abort_unless($this->quienesAtienden($request)->whereKey($asistente->id)->exists(), 404);
        abort_unless($cliente->cliente?->vendedor_id === $asistente->id && $this->usuario($request)->alcanzaCliente($cliente), 404);
        $cliente->cliente->update(['vendedor_id' => null]);
        $this->aviso('Cliente quitado de su cartera.');

        return back();
    }

    protected function rolDeLasCuentas(): RolFijo
    {
        return RolFijo::AsistenteDeCompra;
    }

    /**
     * Los inactivos solo salen si su cuenta se gestiona aquí. Un asistente
     * solo se ve a sí mismo.
     *
     * @return Builder<User>
     */
    private function quienesAtienden(Request $request): Builder
    {
        $usuario = $this->usuario($request);
        $consulta = User::query()
            ->atiendenClientes()
            ->where(fn (Builder $q) => $q
                ->where('activo', true)
                ->orWhereHas('roles', fn (Builder $r) => $r->where('name', RolFijo::AsistenteDeCompra->value)))
            ->when($usuario->soloSuCartera(), fn (Builder $q) => $q->whereKey($usuario->id));

        return SucursalDelPanel::limitar($request, $usuario->limitarASucursales($consulta));
    }

    /**
     * Clientes que quien edita alcanza y que el asistente podría atender.
     *
     * @return Builder<User>
     */
    private function asignables(Request $request, User $asistente): Builder
    {
        $consulta = User::query()
            ->role(RolFijo::Cliente->value)
            ->where('activo', true)
            ->whereHas('cliente', fn (Builder $c) => $c->where('estado', EstadoCliente::Aprobado));

        return $this->usuario($request)->limitarClientes($asistente->limitarASucursales($consulta));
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
