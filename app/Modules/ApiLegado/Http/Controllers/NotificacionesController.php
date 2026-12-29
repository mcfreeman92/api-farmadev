<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Notificaciones de la campana. Reúne las dos formas que había: las rutas
 * "noti*" (notificaciones de Laravel tal cual) y "notifications/*" (lista con
 * notimsg y status, 1 = sin leer). El {user_id} de la ruta se ignora: cada
 * quien ve solo las suyas.
 */
final class NotificacionesController extends Controller
{
    public function todas(Request $request): JsonResponse
    {
        return response()->json($this->usuario($request)->notifications);
    }

    public function sinLeer(Request $request): JsonResponse
    {
        return response()->json($this->usuario($request)->unreadNotifications);
    }

    public function leidas(Request $request): JsonResponse
    {
        return response()->json($this->usuario($request)->readNotifications);
    }

    public function marcarLeida(Request $request, string $id): JsonResponse
    {
        $notificacion = $this->usuario($request)->notifications()->find($id);

        if (! $notificacion instanceof DatabaseNotification) {
            return response()->json(['msg' => 'No se encuentra la notificacion'], 404);
        }

        $notificacion->markAsRead();

        return response()->json(['msg' => 'Notificacion Vista']);
    }

    public function marcarTodas(Request $request): JsonResponse
    {
        $cuantas = $this->usuario($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['msg' => 'Notificaciones marcadas como leídas', 'count' => $cuantas]);
    }

    public function borrarTodas(Request $request): JsonResponse
    {
        $cuantas = $this->usuario($request)->notifications()->delete();

        return response()->json(['msg' => 'Notificaciones eliminadas', 'count' => $cuantas]);
    }

    public function lista(Request $request): JsonResponse
    {
        $notificaciones = $this->usuario($request)->notifications()->latest()->get()
            ->map(fn (DatabaseNotification $n) => $this->comoLista($n, $request))
            ->values();

        return response()->json(['success' => true, 'data' => $notificaciones, 'count' => $notificaciones->count()]);
    }

    public function cambiarEstado(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate(['status' => ['required', 'integer', 'in:0,1']]);
        $notificacion = $this->usuario($request)->notifications()->find($id);

        if (! $notificacion instanceof DatabaseNotification) {
            return $this->noEncontrada();
        }

        (int) $datos['status'] === 1 ? $notificacion->markAsUnread() : $notificacion->markAsRead();

        return response()->json([
            'success' => true,
            'message' => 'Notificación actualizada',
            'data' => $this->comoLista($notificacion, $request),
        ]);
    }

    public function borrar(Request $request, string $id): JsonResponse
    {
        $borradas = $this->usuario($request)->notifications()->whereKey($id)->delete();

        return $borradas > 0
            ? response()->json(['success' => true, 'message' => 'Notificación eliminada'])
            : $this->noEncontrada();
    }

    public function borrarLista(Request $request): JsonResponse
    {
        $borradas = $this->usuario($request)->notifications()->delete();

        return response()->json(['success' => true, 'message' => 'Notificaciones eliminadas', 'deleted_count' => $borradas]);
    }

    /**
     * @return array<string, mixed>
     */
    private function comoLista(DatabaseNotification $notificacion, Request $request): array
    {
        $datos = $notificacion->data;

        return [
            'id' => $notificacion->id,
            'user_id' => $this->usuario($request)->id,
            'notimsg' => $datos['mensaje'] ?? $datos['message'] ?? $datos['titulo'] ?? null,
            'status' => $notificacion->read_at === null ? 1 : 0,
            'created_at' => $notificacion->created_at,
            'updated_at' => $notificacion->updated_at,
            'deleted_at' => null,
        ];
    }

    private function noEncontrada(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Notificación no encontrada'], 404);
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
