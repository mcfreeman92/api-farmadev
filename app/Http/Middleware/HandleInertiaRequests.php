<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Modulo;
use App\Modules\Sistema\Marca\MarcaController;
use App\Modules\Sistema\Panel\Contadores;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'logo' => MarcaController::logo(),
            'auth' => [
                'user' => fn () => $request->user()?->only(['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at']),
                'permisos' => fn () => $this->permisos($request->user()),
            ],
            'modulosActivos' => fn () => array_map(fn (Modulo $modulo) => $modulo->value, Modulo::activos()),
            'panel' => fn () => $this->panel($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Permisos efectivos para mostrar u ocultar opciones en el panel. La
     * autorización real siempre se revisa en el servidor.
     *
     * @return list<string>
     */
    private function permisos(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        if ($user->esAdministrador()) {
            $todos = [];

            foreach (Modulo::cases() as $modulo) {
                array_push($todos, ...$modulo->permisos());
            }

            return $todos;
        }

        /** @var list<string> */
        return $user->getAllPermissions()->pluck('name')->values()->all();
    }

    /**
     * Encabezado y menú del panel: sucursal elegida, insignias y avisos.
     *
     * @return array<string, mixed>|null
     */
    private function panel(Request $request): ?array
    {
        $usuario = $request->user();

        if (! $usuario instanceof User || ! $usuario->puedeEntrarAlPanel()) {
            return null;
        }

        $sucursal = SucursalDelPanel::id($request);

        return [
            'sucursal' => $sucursal,
            'sucursales' => SucursalDelPanel::opciones($usuario),
            'puedeElegirSucursal' => $usuario->tieneAlcanceGlobal(),
            'rol' => $usuario->getRoleNames()->first(),
            'contadores' => app(Contadores::class)->de($usuario, $sucursal),
            'notificacionesSinLeer' => $usuario->unreadNotifications()->count(),
        ];
    }
}
