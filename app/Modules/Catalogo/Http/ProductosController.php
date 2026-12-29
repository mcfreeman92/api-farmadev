<?php

namespace App\Modules\Catalogo\Http;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\PrincipioActivo;
use App\Modules\Catalogo\Producto;
use App\Modules\Inventario\Existencias;
use App\Modules\Inventario\TipoMovimiento;
use App\Modules\Precios\Precio;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use App\Support\Archivos;
use App\Support\ExportarExcel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Productos del catálogo con su precio y existencia por sucursal.
 */
final class ProductosController extends Controller
{
    public function index(Request $request): Response|StreamedResponse
    {
        Gate::authorize('catalogo.ver');
        $usuario = $this->usuario($request);
        $sucursal = SucursalDelPanel::id($request);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer'],
            'laboratorio' => ['nullable', 'integer'],
            'vista' => ['nullable', Rule::in(['sin_stock', 'sin_precio', 'inactivos', 'por_caducar'])],
        ]);
        $q = trim((string) ($filtros['q'] ?? ''));
        $vista = $filtros['vista'] ?? '';

        $consulta = Producto::query()
            ->with([
                'laboratorio:id,nombre',
                'precios' => fn (HasMany $p) => $p->when($sucursal !== null, fn ($w) => $w->where('sucursal_id', $sucursal)),
            ])
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w
                ->where('nombre', 'like', "%{$q}%")
                ->orWhere('sku', 'like', "%{$q}%")
                ->orWhere('codigo_barras', 'like', "%{$q}%")
                ->orWhere('codigo_sap', 'like', "%{$q}%")))
            ->when($filtros['categoria'] ?? null, fn (Builder $c, int $id) => $c->whereHas('categorias', fn (Builder $k) => $k->whereKey($id)))
            ->when($filtros['laboratorio'] ?? null, fn (Builder $c, int $id) => $c->where('laboratorio_id', $id))
            ->when($vista === 'inactivos', fn (Builder $c) => $c->where('activo', false), fn (Builder $c) => $c->where('activo', true))
            ->when($vista === 'sin_stock', fn (Builder $c) => $c->whereHas('precios', fn (Builder $p) => $p->whereNotNull('precio')->where('existencia', '<=', 0)
                ->when($sucursal !== null, fn ($w) => $w->where('sucursal_id', $sucursal))))
            ->when($vista === 'sin_precio', fn (Builder $c) => $c->whereDoesntHave('precios', fn (Builder $p) => $p->whereNotNull('precio')
                ->when($sucursal !== null, fn ($w) => $w->where('sucursal_id', $sucursal))))
            ->when($vista === 'por_caducar', fn (Builder $c) => $c->whereNotNull('caducidad')->whereDate('caducidad', '<=', now()->addDays(90))->orderBy('caducidad'))
            ->orderBy('nombre');

        if ($request->boolean('exportar')) {
            Gate::authorize('catalogo.exportar');

            return ExportarExcel::descargar('productos', ['SKU', 'Código de barras', 'Nombre', 'Laboratorio', 'IVA', 'Activo', 'Caducidad', $sucursal !== null ? 'Precio' : 'Sucursales con precio', 'Existencia'], $consulta, fn (Producto $p) => [
                $p->sku, $p->codigo_barras, $p->nombre, $p->laboratorio?->nombre, (float) $p->iva_tasa, $p->activo, $p->caducidad?->toDateString(),
                $sucursal !== null ? $p->precios->first()?->precio : $p->precios->whereNotNull('precio')->count(), (int) $p->precios->sum('existencia'),
            ]);
        }

        return Inertia::render('productos/index', [
            'productos' => $consulta->paginate(25)->withQueryString()->through(fn (Producto $p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'sku' => $p->sku,
                'imagen' => Archivos::url($p->imagen),
                'laboratorio' => $p->laboratorio?->nombre,
                'activo' => $p->activo,
                'caducidad' => $p->caducidad?->toDateString(),
                'precio' => $sucursal !== null ? $p->precios->first()?->precio : null,
                'existencia' => (int) $p->precios->sum('existencia'),
                'sucursales_con_precio' => $p->precios->whereNotNull('precio')->count(),
            ]),
            'filtros' => ['q' => $q, 'categoria' => (string) ($filtros['categoria'] ?? ''), 'laboratorio' => (string) ($filtros['laboratorio'] ?? ''), 'vista' => $vista],
            'categorias' => $this->opciones(Categoria::class),
            'laboratorios' => $this->opciones(Laboratorio::class),
            'porSucursal' => $sucursal !== null,
            'puedeCrear' => $usuario->can('catalogo.crear'),
            'puedeExportar' => $usuario->can('catalogo.exportar'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('catalogo.crear');

        return $this->formulario($request, null);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('catalogo.crear');
        $producto = new Producto;
        $this->guardar($request, $producto);
        $this->aviso('Producto creado.');

        return redirect()->route('productos.edit', $producto);
    }

    public function edit(Request $request, Producto $producto): Response
    {
        Gate::authorize('catalogo.ver');

        return $this->formulario($request, $producto);
    }

    public function update(Request $request, Producto $producto): RedirectResponse
    {
        Gate::authorize('catalogo.editar');
        $this->guardar($request, $producto);
        $this->aviso('Producto guardado.');

        return back();
    }

    /**
     * Precio (con o sin IVA según la instalación) y existencia por sucursal.
     */
    public function precios(Request $request, Producto $producto, Existencias $existencias): RedirectResponse
    {
        Gate::authorize('precios.editar');
        $usuario = $this->usuario($request);

        $datos = $request->validate([
            'precios' => ['required', 'array'],
            'precios.*.sucursal_id' => ['required', 'integer', 'distinct', Rule::exists('sucursales', 'id')],
            'precios.*.precio' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'precios.*.existencia' => ['required', 'integer', 'min:0', 'max:9999999'],
            'precios.*.existencia_minima' => ['nullable', 'integer', 'min:0', 'max:9999999'],
        ]);

        DB::transaction(function () use ($datos, $producto, $usuario, $existencias) {
            foreach ($datos['precios'] as $fila) {
                if (! $usuario->alcanzaSucursal((int) $fila['sucursal_id'])) {
                    continue;
                }

                Precio::query()->updateOrCreate(
                    ['producto_id' => $producto->id, 'sucursal_id' => (int) $fila['sucursal_id']],
                    [
                        'precio' => $fila['precio'] === null || $fila['precio'] === '' ? null : round((float) $fila['precio'], 2),
                        'existencia_minima' => (int) ($fila['existencia_minima'] ?? 0),
                    ],
                );
                $existencias->mover($producto->id, (int) $fila['sucursal_id'], TipoMovimiento::Ajuste, (int) $fila['existencia'], 'Ajuste desde la ficha del producto', $usuario);
            }
        });

        $this->aviso('Precios y existencias guardados.');

        return back();
    }

    /**
     * Búsqueda rápida para los selectores de producto del panel.
     */
    public function buscar(Request $request): JsonResponse
    {
        abort_unless(Gate::any(['catalogo.ver', 'precios.ver', 'inventario.ver']), 403);
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));

        return response()->json(Producto::query()
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w->where('nombre', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('codigo_barras', $q)))
            ->orderBy('nombre')
            ->limit(15)
            ->get(['id', 'nombre', 'sku'])
            ->map(fn (Producto $p) => ['id' => $p->id, 'nombre' => $p->nombre, 'sku' => $p->sku]));
    }

    private function formulario(Request $request, ?Producto $producto): Response
    {
        $usuario = $this->usuario($request);
        $producto?->load(['categorias:id', 'principiosActivos:id', 'precios']);
        $sucursales = SucursalDelPanel::opciones($usuario);

        return Inertia::render('productos/form', [
            'producto' => $producto === null ? null : [
                'id' => $producto->id,
                'sku' => $producto->sku,
                'codigo_barras' => $producto->codigo_barras ?? '',
                'codigo_sap' => $producto->codigo_sap,
                'nombre' => $producto->nombre,
                'descripcion_corta' => $producto->descripcion_corta ?? '',
                'descripcion' => $producto->descripcion ?? '',
                'imagen' => Archivos::url($producto->imagen),
                'laboratorio_id' => (string) ($producto->laboratorio_id ?? ''),
                'departamento' => $producto->departamento ?? '',
                'presentacion' => $producto->presentacion ?? '',
                'piezas_por_caja' => (string) ($producto->piezas_por_caja ?? ''),
                'iva_tasa' => (string) $producto->iva_tasa,
                'costo' => (string) ($producto->costo ?? ''),
                'venta_maxima_diaria' => (string) $producto->venta_maxima_diaria,
                'temporada' => $producto->temporada,
                'remate' => $producto->remate,
                'caducidad' => $producto->caducidad?->toDateString() ?? '',
                'activo' => $producto->activo,
                'categorias' => $producto->categorias->map(fn ($c) => (string) $c->id)->values(),
                'principios_activos' => $producto->principiosActivos->map(fn ($p) => (string) $p->id)->values(),
            ],
            'precios' => array_map(function (array $s) use ($producto) {
                $precio = $producto?->precios->firstWhere('sucursal_id', $s['id']);

                return [
                    'sucursal_id' => $s['id'],
                    'sucursal' => $s['nombre'],
                    'precio' => $precio?->precio === null ? '' : (string) $precio->precio,
                    'existencia' => (string) ($precio->existencia ?? 0),
                    'existencia_minima' => (string) ($precio->existencia_minima ?? 0),
                ];
            }, $sucursales),
            'categorias' => $this->opciones(Categoria::class),
            'laboratorios' => $this->opciones(Laboratorio::class),
            'principiosActivos' => $this->opciones(PrincipioActivo::class),
            'preciosConIva' => (bool) config('farmadev.precios.incluyen_iva', true),
            'puede' => [
                'editar' => $usuario->can($producto === null ? 'catalogo.crear' : 'catalogo.editar'),
                'precios' => $usuario->can('precios.editar'),
                'costo' => $usuario->esAdministrador() || $usuario->can('reportes.ver'),
            ],
        ]);
    }

    private function guardar(Request $request, Producto $producto): void
    {
        $datos = $request->validate([
            'sku' => ['required', 'string', 'max:60', Rule::unique('productos', 'sku')->ignore($producto->id)],
            'codigo_barras' => ['nullable', 'string', 'max:60'],
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion_corta' => ['nullable', 'string', 'max:500'],
            'descripcion' => ['nullable', 'string', 'max:20000'],
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'laboratorio_id' => ['nullable', 'integer', Rule::exists('laboratorios', 'id')],
            'departamento' => ['nullable', 'string', 'max:100'],
            'presentacion' => ['nullable', 'string', 'max:255'],
            'piezas_por_caja' => ['nullable', 'integer', 'min:1'],
            'iva_tasa' => ['required', 'numeric', Rule::in(['0', '8', '16', '0.00', '8.00', '16.00', 0, 8, 16])],
            'costo' => ['nullable', 'numeric', 'min:0'],
            'venta_maxima_diaria' => ['required', 'integer', 'min:0'],
            'temporada' => ['boolean'],
            'remate' => ['boolean'],
            'caducidad' => ['nullable', 'date_format:Y-m-d'],
            'activo' => ['boolean'],
            'categorias' => ['nullable', 'array'],
            'categorias.*' => ['integer', Rule::exists('categorias', 'id')],
            'principios_activos' => ['nullable', 'array'],
            'principios_activos.*' => ['integer', Rule::exists('principios_activos', 'id')],
        ], ['iva_tasa.in' => 'El IVA es 0, 8 o 16 %.']);

        $usuario = $this->usuario($request);
        $imagen = $datos['imagen'] ?? null;
        $anterior = $producto->imagen;

        $producto->fill([
            'sku' => $datos['sku'],
            'codigo_barras' => $datos['codigo_barras'] ?? null,
            'nombre' => $datos['nombre'],
            'descripcion_corta' => $datos['descripcion_corta'] ?? null,
            'descripcion' => $datos['descripcion'] ?? null,
            'laboratorio_id' => $datos['laboratorio_id'] ?? null,
            'departamento' => $datos['departamento'] ?? null,
            'presentacion' => $datos['presentacion'] ?? null,
            'piezas_por_caja' => $datos['piezas_por_caja'] ?? null,
            'iva_tasa' => (float) $datos['iva_tasa'],
            'venta_maxima_diaria' => (int) $datos['venta_maxima_diaria'],
            'temporada' => (bool) ($datos['temporada'] ?? false),
            'remate' => (bool) ($datos['remate'] ?? false),
            'caducidad' => $datos['caducidad'] ?? null,
            'activo' => (bool) ($datos['activo'] ?? true),
        ]);

        if ($usuario->esAdministrador() || $usuario->can('reportes.ver')) {
            $producto->costo = isset($datos['costo']) ? (string) $datos['costo'] : null;
        }

        if (! $producto->exists) {
            $producto->slug = $this->slug($datos['nombre']);
        }

        if ($imagen instanceof UploadedFile) {
            $ruta = Storage::disk('public')->putFile('productos', $imagen);
            $producto->imagen = $ruta === false ? $anterior : $ruta;
        }

        DB::transaction(function () use ($producto, $datos) {
            $producto->save();
            $producto->categorias()->sync(array_map('intval', $datos['categorias'] ?? []));
            $producto->principiosActivos()->sync(array_map('intval', $datos['principios_activos'] ?? []));
        });

        if ($imagen instanceof UploadedFile && is_string($anterior) && $anterior !== '' && ! str_contains($anterior, '://')) {
            Storage::disk('public')->delete($anterior);
        }
    }

    private function slug(string $nombre): string
    {
        $base = Str::limit(Str::slug($nombre) ?: 'producto', 180, '');
        $slug = $base;

        for ($i = 2; Producto::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /**
     * @param  class-string<Categoria|Laboratorio|PrincipioActivo>  $modelo
     * @return list<array{valor: string, nombre: string}>
     */
    private function opciones(string $modelo): array
    {
        return array_values($modelo::query()->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn ($m) => ['valor' => (string) $m->id, 'nombre' => (string) $m->nombre])->all());
    }
}
