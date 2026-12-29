<?php

namespace App\Modules\ApiLegado;

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\Request;

/**
 * Consultas del catálogo para la API legado: solo productos activos con
 * precio en la sucursal del cliente, con todo lo que la respuesta necesita
 * cargado de una vez.
 */
final class ConsultaCatalogo
{
    public function __construct(private readonly ContextoCliente $contexto) {}

    /**
     * @return Builder<Producto>
     */
    public function base(): Builder
    {
        $sucursal = $this->contexto->sucursalId();

        return Producto::query()
            ->select('productos.*')
            ->join('producto_sucursal as ps', function ($join) use ($sucursal) {
                $join->on('ps.producto_id', '=', 'productos.id')
                    ->where('ps.sucursal_id', $sucursal)
                    ->whereNotNull('ps.precio');
            })
            ->where('productos.activo', true)
            ->with($this->relaciones());
    }

    /**
     * @return array<int|string, mixed>
     */
    public function relaciones(bool $conRelacionados = true): array
    {
        $sucursal = $this->contexto->sucursalId();

        $relaciones = [
            'laboratorio',
            'categorias',
            'imagenes',
            'principiosActivos',
            'precioEnSucursal' => fn (HasOne $q) => $q->where('sucursal_id', $sucursal),
            'promociones' => fn (HasMany $q) => Promocion::limitarAVigentes($q, $sucursal),
        ];

        if ($conRelacionados) {
            $relaciones['relacionados'] = fn ($q) => $q->where('productos.activo', true)->with($this->relaciones(false));
        }

        return $relaciones;
    }

    /**
     * Lo que necesita el listado corto (sin galería ni relacionados).
     *
     * @return array<int|string, mixed>
     */
    public function relacionesCortas(): array
    {
        $sucursal = $this->contexto->sucursalId();

        return [
            'laboratorio',
            'categorias',
            'principiosActivos',
            'precioEnSucursal' => fn (HasOne $q) => $q->where('sucursal_id', $sucursal),
            'promociones' => fn (HasMany $q) => Promocion::limitarAVigentes($q, $sucursal),
        ];
    }

    /**
     * Filtros que aceptan los listados: category y lab (listas separadas por
     * comas), minPrice, maxPrice, onlyPromo, onlyAvailable, orderBy y sortBy.
     *
     * @param  Builder<Producto>  $query
     * @return Builder<Producto>
     */
    public function filtrar(Builder $query, Request $request, string $ordenPorDefecto = 'name'): Builder
    {
        $categorias = $this->ids($request->string('category')->value());
        $laboratorios = $this->ids($request->string('lab')->value());

        $query
            ->when($request->filled('minPrice'), fn (Builder $q) => $q->where('ps.precio', '>=', (float) $request->input('minPrice')))
            ->when($request->filled('maxPrice'), fn (Builder $q) => $q->where('ps.precio', '<=', (float) $request->input('maxPrice')))
            ->when($categorias !== [], fn (Builder $q) => $q->whereHas('categorias', fn (Builder $c) => $c->whereIn('categorias.id', $categorias)))
            ->when($laboratorios !== [], fn (Builder $q) => $q->whereIn('productos.laboratorio_id', $laboratorios))
            ->when($request->boolean('onlyAvailable'), fn (Builder $q) => $q->where('ps.existencia', '>', 0))
            ->when($request->boolean('onlyPromo'), fn (Builder $q) => $q->whereHas(
                'promociones',
                fn (Builder $p) => $p->vigentes($this->contexto->sucursalId()),
            ));

        $direccion = $request->string('sortBy')->lower()->value() === 'desc' ? 'desc' : 'asc';

        return match ($request->string('orderBy', $ordenPorDefecto)->value()) {
            'price' => $query->orderBy('ps.precio', $direccion),
            'newest' => $query->orderBy('productos.created_at', $direccion === 'asc' ? 'desc' : $direccion),
            'relevancia' => $query->withCount('lineasDePedido')->orderBy('lineas_de_pedido_count', 'desc'),
            default => $query->orderBy('productos.nombre', $direccion),
        };
    }

    /**
     * Búsqueda por palabras: cada palabra debe aparecer en algún campo.
     *
     * @param  Builder<Producto>  $query
     * @return Builder<Producto>
     */
    public function buscar(Builder $query, string $criterio): Builder
    {
        $palabras = array_filter(preg_split('/\s+/', trim($criterio)) ?: []);

        foreach ($palabras as $palabra) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $palabra).'%';

            $query->where(fn (Builder $q) => $q
                ->where('productos.nombre', 'like', $like)
                ->orWhere('productos.sku', 'like', $like)
                ->orWhere('productos.codigo_barras', 'like', $like)
                ->orWhere('productos.slug', 'like', $like)
                ->orWhere('productos.descripcion_corta', 'like', $like)
                ->orWhereHas('laboratorio', fn (Builder $l) => $l->where('nombre', 'like', $like))
                ->orWhereHas('categorias', fn (Builder $c) => $c->where('nombre', 'like', $like))
                ->orWhereHas('principiosActivos', fn (Builder $p) => $p->where('nombre', 'like', $like)));
        }

        return $query;
    }

    /**
     * @return list<int>
     */
    private function ids(string $lista): array
    {
        return array_values(array_filter(array_map('intval', explode(',', $lista))));
    }
}
