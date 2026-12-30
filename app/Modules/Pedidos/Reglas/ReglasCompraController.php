<?php

namespace App\Modules\Pedidos\Reglas;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reglas de compra en el panel. Quien tiene alcance por sucursal ve las
 * generales y solo cambia las de la suya.
 */
final class ReglasCompraController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('precios.ver');
        $usuario = $this->usuario($request);

        return Inertia::render('reglas-compra/index', [
            'reglas' => ReglaCompra::query()
                ->when(! $usuario->tieneAlcanceGlobal(), fn (Builder $q) => $q->where(fn (Builder $s) => $s->whereNull('sucursal_id')->orWhere('sucursal_id', $usuario->sucursal_id)))
                ->with('sucursal:id,nombre')
                ->withCount(['productos', 'clientes'])
                ->orderByDesc('activa')->orderBy('nombre')
                ->paginate(30)
                ->through(fn (ReglaCompra $regla) => [
                    'id' => $regla->id,
                    'nombre' => $regla->nombre,
                    'tipo' => $regla->tipo->etiqueta(),
                    'resumen' => $regla->resumen(),
                    'productos' => (int) $regla->getAttribute('productos_count'),
                    'clientes' => (int) $regla->getAttribute('clientes_count'),
                    'sucursal' => $regla->sucursal->nombre ?? null,
                    'inicia_el' => $regla->inicia_el?->toDateString(),
                    'termina_el' => $regla->termina_el?->toDateString(),
                    'activa' => $regla->activa,
                    'editable' => $this->alcanza($usuario, $regla),
                ]),
            'puedeCrear' => $usuario->can('precios.crear'),
            'puedeEditar' => $usuario->can('precios.editar'),
            'puedeEliminar' => $usuario->can('precios.eliminar'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('precios.crear');

        return $this->formulario($request, null);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('precios.crear');
        $this->guardar($request, new ReglaCompra);
        $this->aviso('Regla creada.');

        return redirect()->route('reglas-compra.index');
    }

    public function edit(Request $request, ReglaCompra $regla): Response
    {
        Gate::authorize('precios.ver');
        abort_unless($regla->sucursal_id === null || $this->alcanza($this->usuario($request), $regla), 404);

        return $this->formulario($request, $regla);
    }

    public function update(Request $request, ReglaCompra $regla): RedirectResponse
    {
        Gate::authorize('precios.editar');
        abort_unless($this->alcanza($this->usuario($request), $regla), 403);
        $this->guardar($request, $regla);
        $this->aviso('Regla guardada.');

        return redirect()->route('reglas-compra.index');
    }

    public function destroy(Request $request, ReglaCompra $regla): RedirectResponse
    {
        Gate::authorize('precios.eliminar');
        abort_unless($this->alcanza($this->usuario($request), $regla), 403);
        $regla->delete();
        $this->aviso('Regla eliminada.');

        return back();
    }

    /**
     * Búsqueda de clientes para elegir a quiénes aplica la regla.
     */
    public function clientes(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['precios.crear', 'precios.editar']), 403);
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));

        return response()->json($this->clientesVisibles($this->usuario($request))
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->name, 'detalle' => $u->email]));
    }

    private function formulario(Request $request, ?ReglaCompra $regla): Response
    {
        $usuario = $this->usuario($request);
        $regla?->load(['productos:id,nombre,sku', 'clientes:id,name,email']);

        return Inertia::render('reglas-compra/form', [
            'regla' => $regla === null ? null : [
                'id' => $regla->id,
                'nombre' => $regla->nombre,
                'tipo' => $regla->tipo->value,
                'valor' => (string) (float) $regla->valor,
                'periodo' => $regla->periodo->value,
                'sumar_productos' => $regla->sumar_productos,
                'sucursal_id' => (string) ($regla->sucursal_id ?? ''),
                'inicia_el' => $regla->inicia_el?->toDateString() ?? '',
                'termina_el' => $regla->termina_el?->toDateString() ?? '',
                'mensaje' => $regla->mensaje ?? '',
                'activa' => $regla->activa,
                'productos' => $regla->productos->map(fn (Producto $p) => ['id' => $p->id, 'nombre' => $p->nombre, 'detalle' => $p->sku])->values(),
                'clientes' => $regla->clientes->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->name, 'detalle' => $u->email])->values(),
            ],
            'tipos' => array_map(fn (TipoRegla $tipo) => [
                'valor' => $tipo->value,
                'nombre' => $tipo->etiqueta(),
                'ayuda' => $tipo->ayuda(),
                'admite_productos' => $tipo->admiteProductos(),
                'periodos' => array_map(fn (Periodo $p) => ['valor' => $p->value, 'nombre' => ucfirst($p->etiqueta())], $tipo->periodos()),
            ], TipoRegla::cases()),
            'sucursales' => SucursalDelPanel::opciones($usuario),
            'puedeElegirTodas' => $usuario->tieneAlcanceGlobal(),
            'editable' => $regla === null || ($usuario->can('precios.editar') && $this->alcanza($usuario, $regla)),
        ]);
    }

    private function guardar(Request $request, ReglaCompra $regla): void
    {
        $usuario = $this->usuario($request);
        $tipo = TipoRegla::tryFrom((string) $request->input('tipo'));
        $enPesos = $tipo === TipoRegla::MinimoMonto;

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => ['required', Rule::enum(TipoRegla::class)],
            'valor' => ['required', $enPesos ? 'decimal:0,2' : 'integer', $enPesos ? 'min:0.01' : 'min:1', 'max:9999999'],
            'periodo' => ['required', Rule::in(array_map(fn (Periodo $p) => $p->value, $tipo?->periodos() ?? []))],
            'sumar_productos' => ['required', 'boolean'],
            'sucursal_id' => [$usuario->tieneAlcanceGlobal() ? 'nullable' : 'required', 'integer', Rule::exists('sucursales', 'id')],
            'inicia_el' => ['nullable', 'date_format:Y-m-d'],
            'termina_el' => ['nullable', 'date_format:Y-m-d', ...($request->filled('inicia_el') ? ['after_or_equal:inicia_el'] : [])],
            'mensaje' => ['nullable', 'string', 'max:255'],
            'activa' => ['required', 'boolean'],
            'productos' => ['present', 'array', 'max:500'],
            'productos.*' => ['integer', 'distinct', Rule::exists('productos', 'id')->whereNull('deleted_at')],
            'clientes' => ['present', 'array', 'max:500'],
            'clientes.*' => ['integer', 'distinct'],
        ], ['periodo.in' => 'Ese periodo no se usa con este tipo de regla.']);

        if (isset($datos['sucursal_id'])) {
            abort_unless($usuario->alcanzaSucursal((int) $datos['sucursal_id']), 403);
        }

        // Una regla con clientes nunca puede quedar sin ninguno por un id
        // que no se encontró: aplicaría a todos.
        $clientes = $this->clientesVisibles($usuario)->whereKey($datos['clientes'])->pluck('id');
        abort_if($clientes->count() !== count($datos['clientes']), 422, 'Algún cliente ya no existe. Vuelve a elegirlos.');

        DB::transaction(function () use ($regla, $datos, $tipo, $clientes) {
            $regla->fill([
                ...array_intersect_key($datos, array_flip(['nombre', 'tipo', 'valor', 'periodo', 'sumar_productos', 'activa'])),
                'sucursal_id' => $datos['sucursal_id'] ?? null,
                'inicia_el' => $datos['inicia_el'] ?? null,
                'termina_el' => $datos['termina_el'] ?? null,
                'mensaje' => $datos['mensaje'] ?? null,
            ])->save();
            $regla->productos()->sync($tipo?->admiteProductos() ? $datos['productos'] : []);
            $regla->clientes()->sync($clientes);
        });
    }

    /**
     * @return Builder<User>
     */
    private function clientesVisibles(User $usuario): Builder
    {
        return User::query()
            ->whereHas('cliente')
            ->when(! $usuario->tieneAlcanceGlobal(), fn (Builder $q) => $q->where('sucursal_id', $usuario->sucursal_id));
    }

    private function alcanza(User $usuario, ReglaCompra $regla): bool
    {
        return $usuario->tieneAlcanceGlobal() || ($regla->sucursal_id !== null && $usuario->alcanzaSucursal($regla->sucursal_id));
    }
}
