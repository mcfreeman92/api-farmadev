<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ApiLegado\ConsultaCatalogo;
use App\Modules\ApiLegado\ContextoCliente;
use App\Modules\ApiLegado\PreciosLegado;
use App\Modules\ApiLegado\Recursos\CategoriaRecurso;
use App\Modules\ApiLegado\Recursos\LaboratorioRecurso;
use App\Modules\ApiLegado\Recursos\ProductoCortoRecurso;
use App\Modules\ApiLegado\Recursos\ProductoRecurso;
use App\Modules\ApiLegado\Recursos\PromocionRecurso;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Catálogo de la API legado. Todos los listados muestran solo productos
 * activos con precio en la sucursal del cliente (regla 11).
 */
final class CatalogoController extends Controller
{
    /** Tope de "cant" por página para que nadie pida el catálogo entero. */
    private const POR_PAGINA_MAXIMO = 200;

    public function __construct(
        private readonly ConsultaCatalogo $consulta,
        private readonly ContextoCliente $contexto,
    ) {}

    public function index(Request $request, string $cant): AnonymousResourceCollection
    {
        $query = $this->consulta->filtrar($this->consulta->base(), $request);

        return ProductoRecurso::collection($query->paginate($this->porPagina($cant)));
    }

    public function nuevos(Request $request, string $cant): AnonymousResourceCollection
    {
        return $this->recientes($request, $cant, 30);
    }

    public function ultimaSemana(Request $request, string $cant): AnonymousResourceCollection
    {
        return $this->recientes($request, $cant, 7);
    }

    public function recientes12(): AnonymousResourceCollection
    {
        $productos = $this->consulta->base()
            ->orderByDesc('productos.updated_at')
            ->orderByDesc('productos.created_at')
            ->limit(12)
            ->get();

        return ProductoRecurso::collection($productos);
    }

    public function temporada(): AnonymousResourceCollection
    {
        return ProductoRecurso::collection($this->consulta->base()->where('productos.temporada', true)->orderBy('productos.nombre')->get());
    }

    public function remate(): AnonymousResourceCollection
    {
        return ProductoRecurso::collection($this->consulta->base()->where('productos.remate', true)->orderBy('productos.nombre')->get());
    }

    /**
     * Listado corto para buscadores del front. El backend anterior ignoraba
     * "cant" y devolvía hasta 5000.
     */
    public function todos(): AnonymousResourceCollection
    {
        $productos = $this->consulta->base()
            ->setEagerLoads([])
            ->with($this->consulta->relacionesCortas())
            ->orderByDesc('productos.id')
            ->paginate(5000);

        return ProductoCortoRecurso::collection($productos);
    }

    public function buscar(Request $request, string $criterio, string $cant): AnonymousResourceCollection
    {
        $query = $this->consulta->buscar($this->consulta->base(), $criterio);

        return ProductoRecurso::collection(
            $this->consulta->filtrar($query, $request)->paginate($this->porPagina($cant)),
        );
    }

    public function porCategoria(string $categoria, string $cant): AnonymousResourceCollection
    {
        $productos = $this->consulta->base()
            ->whereHas('categorias', fn (Builder $q) => $q->where('categorias.id', (int) $categoria))
            ->orderBy('productos.nombre')
            ->paginate($this->porPagina($cant));

        return ProductoRecurso::collection($productos);
    }

    public function porLaboratorio(string $laboratorio, string $cant): AnonymousResourceCollection
    {
        $productos = $this->consulta->base()
            ->where('productos.laboratorio_id', (int) $laboratorio)
            ->orderBy('productos.nombre')
            ->paginate($this->porPagina($cant));

        return ProductoRecurso::collection($productos);
    }

    /**
     * Por id o por slug que termina en el SKU, como antes.
     */
    public function mostrar(string $idOSlug): ProductoRecurso|JsonResponse
    {
        $query = Producto::query()->where('activo', true)->with($this->consulta->relaciones());

        if (ctype_digit($idOSlug)) {
            $producto = $query->find((int) $idOSlug);
        } else {
            // El front arma "nombre-del-producto-SKU"; el SKU puede llevar guiones.
            $partes = explode('-', $idOSlug);
            $candidatos = [];

            for ($n = 1; $n <= min(3, count($partes)); $n++) {
                $candidatos[] = implode('-', array_slice($partes, -$n));
            }

            $producto = (clone $query)->where('slug', $idOSlug)->first()
                ?? $query->whereIn('sku', $candidatos)->orderByRaw('LENGTH(sku) DESC')->first();
        }

        if (! $producto instanceof Producto) {
            return response()->json(['msg' => 'El producto con identificador '.$idOSlug.' no existe.'], 404);
        }

        return ProductoRecurso::make($producto);
    }

    /**
     * Promociones vigentes de la sucursal, una por producto (la que se
     * anuncia), paginadas como antes.
     */
    public function promociones(Request $request, PreciosLegado $precios): AnonymousResourceCollection
    {
        $orden = in_array($request->query('orderBy'), ['hierarchy', 'discount', 'end_date', 'start_date'], true)
            ? (string) $request->query('orderBy')
            : 'hierarchy';
        $columna = ['hierarchy' => 'jerarquia', 'discount' => 'descuento', 'end_date' => 'termina_el', 'start_date' => 'inicia_el'][$orden];
        $descendente = strtolower((string) $request->query('order', 'desc')) !== 'asc';
        $porPagina = $this->porPagina((string) $request->query('paginate', '10'));

        $anunciadas = $this->consulta->base()
            ->whereHas('promociones', fn (Builder $q) => $q->vigentes($this->contexto->sucursalId()))
            ->get()
            ->map(function (Producto $producto) use ($precios) {
                $promocion = $precios->promocion($producto);
                $promocion?->setRelation('producto', $producto);

                return $promocion;
            })
            ->filter()
            ->sortBy(fn (Promocion $p) => $p->getAttribute($columna), SORT_REGULAR, $descendente)
            ->values();

        $pagina = LengthAwarePaginator::resolveCurrentPage();

        return PromocionRecurso::collection(new LengthAwarePaginator(
            $anunciadas->forPage($pagina, $porPagina)->values(),
            $anunciadas->count(),
            $porPagina,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()],
        ));
    }

    public function categorias(): AnonymousResourceCollection
    {
        $sucursal = $this->contexto->sucursalId();

        return CategoriaRecurso::collection(
            Categoria::query()
                ->where('activa', true)
                ->withCount(['productos' => fn (Builder $q) => $q
                    ->where('productos.activo', true)
                    ->whereHas('precios', fn (Builder $p) => $p->where('sucursal_id', $sucursal)->whereNotNull('precio'))])
                ->orderBy('orden')
                ->orderBy('id')
                ->get(),
        );
    }

    public function laboratorios(): AnonymousResourceCollection
    {
        return LaboratorioRecurso::collection(
            Laboratorio::query()
                ->where('activo', true)
                ->withCount(['productos' => fn (Builder $q) => $q->where('activo', true)])
                ->orderByDesc('productos_count')
                ->orderBy('nombre')
                ->get(),
        );
    }

    private function recientes(Request $request, string $cant, int $dias): AnonymousResourceCollection
    {
        $query = $this->consulta->base()->where('productos.created_at', '>=', now()->subDays($dias));

        return ProductoRecurso::collection($this->consulta->filtrar($query, $request)->paginate($this->porPagina($cant)));
    }

    private function porPagina(string $cant): int
    {
        return max(1, min(self::POR_PAGINA_MAXIMO, (int) $cant));
    }
}
