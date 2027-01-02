<?php

namespace App\Modules\Pedidos\Http;

use App\Http\Controllers\Controller;
use App\Modules\Pedidos\Calificacion;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Calificaciones que dejan los clientes a sus pedidos.
 */
final class CalificacionesController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('pedidos.ver');
        $usuario = $this->usuario($request);
        $filtros = $request->validate([
            'estrellas' => ['nullable', 'integer', 'between:1,5'],
            'sin_respuesta' => ['nullable', 'boolean'],
        ]);

        $base = fn () => Calificacion::query()->whereHas('pedido', fn (Builder $p) => SucursalDelPanel::limitar($request, $usuario->limitarPedidos($p)));

        $lista = $base()
            ->with(['pedido:id,folio,sucursal_id', 'pedido.sucursal:id,nombre', 'user:id,name'])
            ->when($filtros['estrellas'] ?? null, fn (Builder $c, int|string $e) => $c->where('estrellas', (int) $e))
            ->when((bool) ($filtros['sin_respuesta'] ?? false), fn (Builder $c) => $c->whereNull('respuesta'))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Calificacion $c) => [
                'id' => $c->id,
                'pedido_id' => $c->pedido_id,
                'folio' => $c->pedido->folio ?? '',
                'sucursal' => $c->pedido?->sucursal?->nombre,
                'cliente' => $c->user->name ?? '',
                'estrellas' => $c->estrellas,
                'comentario' => $c->comentario,
                'respuesta' => $c->respuesta,
                'fecha' => $c->created_at?->toIso8601String(),
            ]);

        $resumen = $base()->selectRaw('COUNT(*) as total, AVG(estrellas) as promedio')->toBase()->first();

        return Inertia::render('calificaciones/index', [
            'calificaciones' => $lista,
            'filtros' => ['estrellas' => (string) ($filtros['estrellas'] ?? ''), 'sin_respuesta' => (bool) ($filtros['sin_respuesta'] ?? false)],
            'resumen' => ['total' => (int) ($resumen->total ?? 0), 'promedio' => round((float) ($resumen->promedio ?? 0), 1)],
            'puedeResponder' => $usuario->can('pedidos.editar'),
        ]);
    }

    public function responder(Request $request, Calificacion $calificacion): RedirectResponse
    {
        Gate::authorize('pedidos.editar');
        $usuario = $this->usuario($request);
        $calificacion->loadMissing('pedido');
        abort_unless($calificacion->pedido !== null && $usuario->alcanzaPedido($calificacion->pedido), 404);

        $datos = $request->validate(['respuesta' => ['required', 'string', 'max:1000']]);
        $calificacion->update(['respuesta' => $datos['respuesta'], 'respondido_por' => $usuario->id, 'respondido_en' => now()]);
        $this->aviso('Respuesta guardada.');

        return back();
    }
}
