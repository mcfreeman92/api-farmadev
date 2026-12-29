<?php

namespace App\Modules\ApiV2\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ApiLegado\ConsultaCatalogo;
use App\Modules\ApiLegado\ContextoCliente;
use App\Modules\ApiV2\Formato;
use App\Modules\ApiV2\Paginado;
use App\Modules\ApiV2\Problema;
use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ProductosController extends Controller
{
    public function __construct(
        private readonly ConsultaCatalogo $consulta,
        private readonly ContextoCliente $contexto,
        private readonly Formato $formato,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'string', 'max:500'],
            'laboratorio' => ['nullable', 'string', 'max:500'],
            'con_promocion' => ['nullable', Rule::in(['0', '1', 'true', 'false'])],
            'disponibles' => ['nullable', Rule::in(['0', '1', 'true', 'false'])],
            'orden' => ['nullable', Rule::in(['nombre', '-nombre', 'precio', '-precio', 'recientes', 'relevancia'])],
            'pagina' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $sucursal = $this->contexto->sucursalId();
        $categorias = $this->ids($datos['categoria'] ?? null);
        $laboratorios = $this->ids($datos['laboratorio'] ?? null);

        $consulta = Producto::query()
            ->select('productos.*')
            ->join('producto_sucursal as ps', fn ($join) => $join->on('ps.producto_id', '=', 'productos.id')
                ->where('ps.sucursal_id', $sucursal)
                ->whereNotNull('ps.precio'))
            ->where('productos.activo', true)
            ->with($this->consulta->relacionesCortas())
            ->when($categorias !== [], fn (Builder $q) => $q->whereHas('categorias', fn (Builder $c) => $c->whereIn('categorias.id', $categorias)))
            ->when($laboratorios !== [], fn (Builder $q) => $q->whereIn('productos.laboratorio_id', $laboratorios))
            ->when($request->boolean('disponibles'), fn (Builder $q) => $q->where('ps.existencia', '>', 0))
            ->when($request->boolean('con_promocion'), fn (Builder $q) => $q->whereHas('promociones', fn ($p) => Promocion::limitarAVigentes($p, $sucursal)));

        if (filled($datos['buscar'] ?? null)) {
            $this->consulta->buscar($consulta, (string) $datos['buscar']);
        }

        $orden = $datos['orden'] ?? (filled($datos['buscar'] ?? null) ? 'relevancia' : 'nombre');

        match ($orden) {
            '-nombre' => $consulta->orderByDesc('productos.nombre'),
            'precio' => $consulta->orderBy('ps.precio'),
            '-precio' => $consulta->orderByDesc('ps.precio'),
            'recientes' => $consulta->orderByDesc('productos.created_at'),
            'relevancia' => $consulta->withCount('lineasDePedido')->orderByDesc('lineas_de_pedido_count')->orderBy('productos.nombre'),
            default => $consulta->orderBy('productos.nombre'),
        };

        $pagina = $consulta->orderBy('productos.id')->paginate(Paginado::porPagina($request), ['productos.*'], 'pagina');

        return Paginado::respuesta($pagina, array_values($pagina->getCollection()->map($this->formato->producto(...))->all()));
    }

    public function show(string $slug): JsonResponse
    {
        $sucursal = $this->contexto->sucursalId();

        $producto = Producto::query()
            ->where('activo', true)
            ->where(fn (Builder $q) => $q->where('slug', $slug)->orWhere('sku', $slug))
            ->whereHas('precios', fn (Builder $q) => $q->where('sucursal_id', $sucursal))
            ->with($this->consulta->relacionesCortas())
            ->first();

        return $producto instanceof Producto
            ? response()->json($this->formato->producto($producto))
            : Problema::respuesta(404, 'no-encontrado', 'No encontramos ese producto en tu sucursal.');
    }

    /**
     * @return list<int>
     */
    private function ids(?string $lista): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $lista))));
    }
}
