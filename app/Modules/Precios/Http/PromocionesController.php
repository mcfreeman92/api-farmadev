<?php

namespace App\Modules\Precios\Http;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Producto;
use App\Modules\Pedidos\PedidoLinea;
use App\Modules\Precios\MotorPrecios;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Promociones normal, volumen y AxB (reglas 1 a 3) con su rendimiento:
 * piezas vendidas con la promoción, ahorro dado y venta.
 */
final class PromocionesController extends Controller
{
    public function index(Request $request, MotorPrecios $motor): Response
    {
        Gate::authorize('precios.ver');
        $usuario = $this->usuario($request);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::in(['vigentes', 'futuras', 'vencidas'])],
            'tipo' => ['nullable', Rule::enum(TipoPromocion::class)],
        ]);
        $q = trim((string) ($filtros['q'] ?? ''));
        $hoy = now()->toDateString();
        $estado = $filtros['estado'] ?? 'vigentes';
        $sucursal = SucursalDelPanel::id($request);

        $pagina = Promocion::query()
            ->with(['producto:id,nombre,sku', 'sucursal:id,nombre'])
            ->when($sucursal !== null, fn (Builder $c) => $c->where(fn (Builder $w) => $w->whereNull('sucursal_id')->orWhere('sucursal_id', $sucursal)))
            ->when(! $usuario->tieneAlcanceGlobal(), fn (Builder $c) => $c->where(fn (Builder $w) => $w->whereNull('sucursal_id')->orWhere('sucursal_id', $usuario->sucursal_id)))
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w->where('nombre', 'like', "%{$q}%")
                ->orWhereHas('producto', fn (Builder $p) => $p->where('nombre', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"))))
            ->when($filtros['tipo'] ?? null, fn (Builder $c, string $t) => $c->where('tipo', $t))
            ->when($estado === 'vigentes', fn (Builder $c) => $c->whereDate('inicia_el', '<=', $hoy)->whereDate('termina_el', '>=', $hoy))
            ->when($estado === 'futuras', fn (Builder $c) => $c->whereDate('inicia_el', '>', $hoy))
            ->when($estado === 'vencidas', fn (Builder $c) => $c->whereDate('termina_el', '<', $hoy))
            ->orderByDesc('termina_el')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $rendimiento = PedidoLinea::query()
            ->whereIn('promocion_id', $pagina->getCollection()->modelKeys())
            ->whereHas('pedido.estadoPago', fn (Builder $e) => $e->whereNotIn('clave', ['cancelado', 'rechazado', 'reembolsado']))
            ->selectRaw('promocion_id, SUM(cantidad) as piezas, SUM(descuento) as ahorro, SUM(total) as venta, COUNT(DISTINCT pedido_id) as pedidos')
            ->groupBy('promocion_id')
            ->get()
            ->keyBy('promocion_id');

        return Inertia::render('promociones/index', [
            'promociones' => $pagina->through(function (Promocion $p) use ($motor, $rendimiento) {
                $r = $rendimiento->get($p->id);

                return [
                    'id' => $p->id,
                    'nombre' => $p->nombre,
                    'etiqueta' => $motor->etiqueta($p),
                    'tipo' => $p->tipo->value,
                    'producto' => $p->producto->nombre ?? null,
                    'sku' => $p->producto->sku ?? null,
                    'sucursal' => $p->sucursal->nombre ?? 'Todas',
                    'jerarquia' => $p->jerarquia,
                    'inicia_el' => $p->inicia_el->toDateString(),
                    'termina_el' => $p->termina_el->toDateString(),
                    'origen' => $p->origen,
                    'piezas' => (int) ($r?->getAttribute('piezas') ?? 0),
                    'pedidos' => (int) ($r?->getAttribute('pedidos') ?? 0),
                    'ahorro' => (float) ($r?->getAttribute('ahorro') ?? 0),
                    'venta' => (float) ($r?->getAttribute('venta') ?? 0),
                ];
            }),
            'filtros' => ['q' => $q, 'estado' => $estado, 'tipo' => $filtros['tipo'] ?? ''],
            'puedeCrear' => $usuario->can('precios.crear'),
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
        $promocion = new Promocion(['origen' => 'manual']);
        $this->guardar($request, $promocion);
        $this->aviso('Promoción creada.');

        return redirect()->route('promociones.index');
    }

    public function edit(Request $request, Promocion $promocion): Response
    {
        Gate::authorize('precios.ver');
        $this->asegurar($request, $promocion);

        return $this->formulario($request, $promocion);
    }

    public function update(Request $request, Promocion $promocion): RedirectResponse
    {
        Gate::authorize('precios.editar');
        $this->asegurar($request, $promocion);
        $this->guardar($request, $promocion);
        $this->aviso('Promoción guardada.');

        return redirect()->route('promociones.index');
    }

    public function destroy(Request $request, Promocion $promocion): RedirectResponse
    {
        Gate::authorize('precios.eliminar');
        $this->asegurar($request, $promocion);
        $promocion->delete();
        $this->aviso('Promoción eliminada.');

        return back();
    }

    /**
     * Búsqueda de productos para elegir el de la promoción.
     */
    public function buscarProductos(Request $request): JsonResponse
    {
        Gate::authorize('precios.ver');
        $q = trim($request->string('q')->value());

        $productos = Producto::query()
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w->where('nombre', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")))
            ->orderBy('nombre')
            ->limit(15)
            ->get(['id', 'nombre', 'sku'])
            ->map(fn (Producto $p) => ['id' => $p->id, 'nombre' => $p->nombre, 'sku' => $p->sku]);

        return response()->json($productos);
    }

    private function formulario(Request $request, ?Promocion $promocion): Response
    {
        $usuario = $this->usuario($request);
        $promocion?->load('producto:id,nombre,sku');

        return Inertia::render('promociones/form', [
            'promocion' => $promocion === null ? null : [
                'id' => $promocion->id,
                'nombre' => $promocion->nombre,
                'descripcion' => $promocion->descripcion ?? '',
                'tipo' => $promocion->tipo->value,
                'producto' => $promocion->producto === null ? null : ['id' => $promocion->producto->id, 'nombre' => $promocion->producto->nombre, 'sku' => $promocion->producto->sku],
                'sucursal_id' => (string) ($promocion->sucursal_id ?? ''),
                'descuento' => (string) $promocion->descuento,
                'cantidad_minima' => (string) $promocion->cantidad_minima,
                'piezas_lleva' => (string) ($promocion->piezas_lleva ?? ''),
                'piezas_paga' => (string) ($promocion->piezas_paga ?? ''),
                'jerarquia' => (string) $promocion->jerarquia,
                'inicia_el' => $promocion->inicia_el->toDateString(),
                'termina_el' => $promocion->termina_el->toDateString(),
                'origen' => $promocion->origen,
            ],
            'sucursales' => SucursalDelPanel::opciones($usuario),
            'puedeElegirTodas' => $usuario->tieneAlcanceGlobal(),
            'editable' => $usuario->can($promocion === null ? 'precios.crear' : 'precios.editar'),
        ]);
    }

    private function guardar(Request $request, Promocion $promocion): void
    {
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'tipo' => ['required', Rule::enum(TipoPromocion::class)],
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')],
            'sucursal_id' => [$usuario->tieneAlcanceGlobal() ? 'nullable' : 'required', 'integer', Rule::exists('sucursales', 'id')],
            'descuento' => ['required_unless:tipo,axb', 'nullable', 'numeric', 'gt:0', 'max:100'],
            'cantidad_minima' => ['required_if:tipo,volumen', 'nullable', 'integer', 'min:1'],
            'piezas_lleva' => ['required_if:tipo,axb', 'nullable', 'integer', 'min:2'],
            'piezas_paga' => ['required_if:tipo,axb', 'nullable', 'integer', 'min:1', 'lt:piezas_lleva'],
            'jerarquia' => ['required', 'integer', 'min:0', 'max:1000'],
            'inicia_el' => ['required', 'date_format:Y-m-d'],
            'termina_el' => ['required', 'date_format:Y-m-d', 'after_or_equal:inicia_el'],
        ], [
            'piezas_paga.lt' => 'Paga debe ser menor que lleva.',
            'descuento.required_unless' => 'Escribe el porcentaje de descuento.',
        ]);

        if (isset($datos['sucursal_id'])) {
            abort_unless($usuario->alcanzaSucursal((int) $datos['sucursal_id']), 403);
        }

        $tipo = TipoPromocion::from($datos['tipo']);

        $promocion->fill([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'tipo' => $tipo,
            'producto_id' => (int) $datos['producto_id'],
            'sucursal_id' => isset($datos['sucursal_id']) ? (int) $datos['sucursal_id'] : null,
            'descuento' => $tipo === TipoPromocion::AxB ? 0 : (float) $datos['descuento'],
            'cantidad_minima' => $tipo === TipoPromocion::Volumen ? (int) $datos['cantidad_minima'] : 1,
            'piezas_lleva' => $tipo === TipoPromocion::AxB ? (int) $datos['piezas_lleva'] : null,
            'piezas_paga' => $tipo === TipoPromocion::AxB ? (int) $datos['piezas_paga'] : null,
            'jerarquia' => (int) $datos['jerarquia'],
            'inicia_el' => $datos['inicia_el'],
            'termina_el' => $datos['termina_el'],
        ])->save();
    }

    private function asegurar(Request $request, Promocion $promocion): void
    {
        $usuario = $this->usuario($request);
        abort_unless($promocion->sucursal_id === null ? true : $usuario->alcanzaSucursal($promocion->sucursal_id), 404);
        abort_if($promocion->sucursal_id === null && ! $usuario->tieneAlcanceGlobal() && $request->isMethod('GET') === false, 403);
    }
}
