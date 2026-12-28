<?php

namespace App\Modules\Sistema\Panel;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

final class PanelController extends Controller
{
    public function elegirSucursal(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $datos = $request->validate(['sucursal_id' => ['nullable', 'integer']]);
        $id = isset($datos['sucursal_id']) ? (int) $datos['sucursal_id'] : null;

        abort_unless($usuario->tieneAlcanceGlobal(), 403);
        abort_if($id !== null && ! in_array($id, array_column(SucursalDelPanel::opciones($usuario), 'id'), true), 422);

        $request->session()->put(SucursalDelPanel::SESION, $id);

        return back();
    }

    public function notificaciones(Request $request): Response
    {
        $usuario = $this->usuario($request);

        $pagina = $usuario->notifications()->latest()->paginate(30)->through(fn (DatabaseNotification $n) => $this->notificacion($n));

        return Inertia::render('notificaciones', ['notificaciones' => $pagina]);
    }

    public function recientes(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);

        return response()->json([
            'sin_leer' => $usuario->unreadNotifications()->count(),
            'recientes' => $usuario->notifications()->latest()->limit(8)->get()->map(fn (DatabaseNotification $n) => $this->notificacion($n))->values(),
        ]);
    }

    public function leer(Request $request, string $id): RedirectResponse
    {
        $this->usuario($request)->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return back();
    }

    public function leerTodas(Request $request): RedirectResponse
    {
        $this->usuario($request)->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function notificacion(DatabaseNotification $notificacion): array
    {
        $datos = $notificacion->data;

        return [
            'id' => $notificacion->id,
            'titulo' => (string) ($datos['titulo'] ?? $datos['title'] ?? 'Aviso'),
            'mensaje' => (string) ($datos['mensaje'] ?? $datos['message'] ?? ''),
            'enlace' => match (true) {
                is_string($datos['enlace'] ?? null) && str_starts_with($datos['enlace'], '/') && ! str_starts_with($datos['enlace'], '//') => $datos['enlace'],
                is_numeric($datos['pedido_id'] ?? null) => '/pedidos/'.(int) $datos['pedido_id'],
                is_numeric($datos['cliente_id'] ?? null) => '/clientes/'.(int) $datos['cliente_id'],
                default => null,
            },
            'leida' => $notificacion->read_at !== null,
            'fecha' => $notificacion->created_at?->toIso8601String(),
        ];
    }
}
