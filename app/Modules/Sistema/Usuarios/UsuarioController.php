<?php

namespace App\Modules\Sistema\Usuarios;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UsuarioController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $busqueda = $request->string('q')->trim()->value();

        $usuarios = $actor->limitarASucursales(User::query()->internos())
            ->with(['roles:id,name', 'sucursal:id,nombre'])
            ->when($busqueda !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query
                    ->where('name', 'like', "%{$busqueda}%")
                    ->orWhere('email', 'like', "%{$busqueda}%"),
            ))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $usuario) => [
                'id' => $usuario->id,
                'nombre' => $usuario->name,
                'email' => $usuario->email,
                'sucursal' => $usuario->sucursal?->nombre,
                'roles' => $usuario->roles->pluck('name'),
                'activo' => $usuario->activo,
                'puedeEditar' => $actor->can('update', $usuario),
                'puedeCambiarEstado' => $actor->can('cambiarEstado', $usuario),
            ]);

        return Inertia::render('sistema/usuarios/index', [
            'usuarios' => $usuarios,
            'filtros' => ['q' => $busqueda],
            'puedeCrear' => $actor->can('create', User::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', User::class);

        return $this->formulario($request, null);
    }

    public function store(GuardarUsuarioRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $usuario = User::create([
                'name' => $request->string('name')->value(),
                'email' => $request->string('email')->value(),
                'password' => $request->string('password')->value(),
                'sucursal_id' => $request->integer('sucursal_id'),
            ]);

            $this->sincronizarRoles($request->user(), $usuario, $request->array('roles'));
        });

        $this->aviso(__('Usuario creado.'));

        return to_route('sistema.usuarios.index');
    }

    public function edit(Request $request, User $usuario): Response
    {
        Gate::authorize('update', $usuario);

        return $this->formulario($request, $usuario);
    }

    public function update(GuardarUsuarioRequest $request, User $usuario): RedirectResponse
    {
        DB::transaction(function () use ($request, $usuario) {
            $usuario->fill([
                'name' => $request->string('name')->value(),
                'email' => $request->string('email')->value(),
                'sucursal_id' => $request->integer('sucursal_id'),
            ]);

            if ($request->filled('password')) {
                $usuario->password = $request->string('password')->value();
            }

            $usuario->save();

            $this->sincronizarRoles($request->user(), $usuario, $request->array('roles'));
        });

        $this->aviso(__('Usuario actualizado.'));

        return to_route('sistema.usuarios.index');
    }

    public function cambiarEstado(User $usuario): RedirectResponse
    {
        Gate::authorize('cambiarEstado', $usuario);

        $usuario->update(['activo' => ! $usuario->activo]);

        if (! $usuario->activo) {
            // Corta también sus sesiones de API.
            $usuario->tokens()->delete();
        }

        $this->aviso($usuario->activo ? __('Usuario activado.') : __('Usuario desactivado.'));

        return back();
    }

    private function formulario(Request $request, ?User $usuario): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('sistema/usuarios/form', [
            'usuario' => $usuario === null ? null : [
                'id' => $usuario->id,
                'name' => $usuario->name,
                'email' => $usuario->email,
                'sucursal_id' => $usuario->sucursal_id,
                'roles' => $usuario->roles()->pluck('name')
                    ->intersect(RolesAsignables::para($actor))
                    ->values(),
            ],
            'roles' => RolesAsignables::para($actor),
            'sucursales' => $actor->limitarASucursales(Sucursal::query(), 'id')
                ->where('activa', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre']),
        ]);
    }

    /**
     * Los roles que el usuario ya tenía y que quien edita no puede dar se
     * conservan: no aparecen en su formulario, pero tampoco se pierden.
     *
     * @param  array<int, mixed>  $roles
     */
    private function sincronizarRoles(?User $actor, User $usuario, array $roles): void
    {
        $antes = $usuario->roles()->pluck('name')->sort()->values()->all();
        $asignables = $actor === null ? [] : RolesAsignables::para($actor);
        $conservados = array_diff($antes, $asignables);

        $despues = collect([...$roles, ...$conservados])
            ->map(fn ($rol) => (string) $rol)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $usuario->syncRoles(Rol::query()->whereIn('name', $despues)->get());

        if ($antes !== $despues) {
            activity('usuarios')
                ->performedOn($usuario)
                ->event('roles')
                ->withProperties(['old' => ['roles' => $antes], 'attributes' => ['roles' => $despues]])
                ->log('Roles del usuario actualizados');
        }
    }
}
