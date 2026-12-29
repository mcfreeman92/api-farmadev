<?php

namespace App\Modules\Asistente\Herramientas;

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Precio;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Panel: precio, existencia y costo de productos en las sucursales que el
 * usuario alcanza. Solo lee.
 */
final class ConsultarProductos implements Tool
{
    public function __construct(private readonly User $usuario) {}

    public function description(): string
    {
        return 'Busca productos por nombre, SKU o código de barras y regresa precio y existencia por sucursal (y costo si el usuario puede verlo).';
    }

    public function handle(Request $request): string
    {
        if (! $this->usuario->can('catalogo.ver')) {
            return 'Este usuario no tiene permiso para ver el catálogo.';
        }

        $texto = mb_substr(trim((string) ($request['texto'] ?? '')), 0, 100);
        $costo = $this->usuario->esAdministrador() || $this->usuario->can('reportes.ver');

        $productos = Producto::query()
            ->where(fn (Builder $w) => $w->where('nombre', 'like', "%{$texto}%")->orWhere('sku', 'like', "%{$texto}%")->orWhere('codigo_barras', $texto))
            ->with(['precios' => fn ($p) => $p->when(! $this->usuario->tieneAlcanceGlobal(), fn ($q) => $q->where('sucursal_id', $this->usuario->sucursal_id))->with('sucursal:id,nombre')])
            ->limit(10)
            ->get();

        return (string) json_encode($productos->map(fn (Producto $p) => [
            'sku' => $p->sku,
            'nombre' => $p->nombre,
            'activo' => $p->activo,
            'costo' => $costo ? $p->costo : null,
            'sucursales' => $p->precios->map(fn (Precio $s) => [
                'sucursal' => $s->sucursal->nombre ?? null,
                'precio' => $s->precio,
                'existencia' => $s->existencia,
            ])->values()->all(),
        ])->values()->all(), JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['texto' => $schema->string()->description('Nombre, SKU o código de barras')->required()];
    }
}
