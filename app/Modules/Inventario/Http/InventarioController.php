<?php

namespace App\Modules\Inventario\Http;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Producto;
use App\Modules\Inventario\Existencias;
use App\Modules\Inventario\Movimiento;
use App\Modules\Inventario\TipoMovimiento;
use App\Modules\Precios\Precio;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inventario: alertas (sin existencia, existencia baja, por caducar),
 * movimientos y registro manual de entradas, salidas y ajustes.
 */
final class InventarioController extends Controller
{
    public const DIAS_CADUCIDAD = 60;

    public function index(Request $request): Response
    {
        Gate::authorize('inventario.ver');
        $usuario = $this->usuario($request);
        $filtros = $request->validate([
            'alerta' => ['nullable', Rule::in(['sin_stock', 'bajo', 'por_caducar'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $alerta = $filtros['alerta'] ?? 'sin_stock';
        $q = trim((string) ($filtros['q'] ?? ''));

        $base = fn (): Builder => SucursalDelPanel::limitar($request, $usuario->limitarASucursales(Precio::query()), 'producto_sucursal.sucursal_id')
            ->whereNotNull('precio')
            ->whereHas('producto', fn (Builder $p) => $p->where('activo', true)
                ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('nombre', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"))));

        $filas = $this->alerta($base(), $alerta)
            ->with(['producto:id,sku,nombre,caducidad,imagen', 'sucursal:id,nombre'])
            ->orderBy('existencia')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Precio $p) => [
                'producto_id' => $p->producto_id,
                'sucursal_id' => $p->sucursal_id,
                'sku' => $p->producto->sku ?? '',
                'producto' => $p->producto->nombre ?? '',
                'sucursal' => $p->sucursal->nombre ?? '',
                'existencia' => $p->existencia,
                'minima' => $p->existencia_minima,
                'caducidad' => $p->producto?->caducidad?->toDateString(),
            ]);

        return Inertia::render('inventario/index', [
            'filas' => $filas,
            'alerta' => $alerta,
            'q' => $q,
            'conteos' => array_map(fn (string $a) => $this->alerta($base(), $a)->count(), ['sin_stock' => 'sin_stock', 'bajo' => 'bajo', 'por_caducar' => 'por_caducar']),
            'diasCaducidad' => self::DIAS_CADUCIDAD,
            'tipos' => array_map(fn (TipoMovimiento $t) => ['valor' => $t->value, 'nombre' => $t->nombre()], [TipoMovimiento::Entrada, TipoMovimiento::Salida, TipoMovimiento::Ajuste]),
            'sucursales' => SucursalDelPanel::opciones($usuario),
            'puedeMover' => $usuario->can('inventario.editar'),
        ]);
    }

    /**
     * @param  Builder<Precio>  $consulta
     * @return Builder<Precio>
     */
    private function alerta(Builder $consulta, string $alerta): Builder
    {
        return match ($alerta) {
            'bajo' => $consulta->where('existencia', '>', 0)->where('existencia_minima', '>', 0)->whereColumn('existencia', '<=', 'existencia_minima'),
            'por_caducar' => $consulta->where('existencia', '>', 0)->whereHas('producto', fn (Builder $p) => $p->whereNotNull('caducidad')->where('caducidad', '<=', now()->addDays(self::DIAS_CADUCIDAD)->toDateString())),
            default => $consulta->where('existencia', '<=', 0),
        };
    }

    public function movimientos(Request $request): Response
    {
        Gate::authorize('inventario.ver');
        $usuario = $this->usuario($request);
        $filtros = $request->validate([
            'tipo' => ['nullable', Rule::enum(TipoMovimiento::class)],
            'producto' => ['nullable', 'integer'],
        ]);

        $movimientos = SucursalDelPanel::limitar($request, $usuario->limitarASucursales(Movimiento::query()))
            ->with(['producto:id,sku,nombre', 'sucursal:id,nombre', 'user:id,name'])
            ->when($filtros['tipo'] ?? null, fn (Builder $c, string $tipo) => $c->where('tipo', $tipo))
            ->when($filtros['producto'] ?? null, fn (Builder $c, int|string $id) => $c->where('producto_id', (int) $id))
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Movimiento $m) => [
                'id' => $m->id,
                'fecha' => $m->created_at?->toIso8601String(),
                'producto' => $m->producto->nombre ?? '',
                'sku' => $m->producto->sku ?? '',
                'sucursal' => $m->sucursal->nombre ?? '',
                'tipo' => $m->tipo->value,
                'tipo_nombre' => $m->tipo->nombre(),
                'cantidad' => $m->cantidad,
                'anterior' => $m->existencia_anterior,
                'nueva' => $m->existencia_nueva,
                'motivo' => $m->motivo,
                'usuario' => $m->user->name ?? null,
            ]);

        return Inertia::render('inventario/movimientos', [
            'movimientos' => $movimientos,
            'filtros' => ['tipo' => $filtros['tipo'] ?? '', 'producto' => (string) ($filtros['producto'] ?? '')],
            'tipos' => array_map(fn (TipoMovimiento $t) => ['valor' => $t->value, 'nombre' => $t->nombre()], TipoMovimiento::cases()),
        ]);
    }

    public function mover(Request $request, Existencias $existencias): RedirectResponse
    {
        Gate::authorize('inventario.editar');
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')],
            'sucursal_id' => ['required', 'integer', Rule::exists('sucursales', 'id')],
            'tipo' => ['required', Rule::in(['entrada', 'salida', 'ajuste'])],
            'cantidad' => ['required', 'integer', 'min:0', 'max:9999999'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);
        abort_unless($usuario->alcanzaSucursal((int) $datos['sucursal_id']), 403);

        $movimiento = $existencias->mover((int) $datos['producto_id'], (int) $datos['sucursal_id'], TipoMovimiento::from($datos['tipo']), (int) $datos['cantidad'], $datos['motivo'], $usuario);
        $producto = Producto::query()->whereKey($datos['producto_id'])->value('nombre');

        $this->aviso($movimiento === null
            ? 'La existencia de '.$producto.' no cambió.'
            : 'Existencia de '.$producto.': '.$movimiento->existencia_nueva.'.');

        return back();
    }
}
