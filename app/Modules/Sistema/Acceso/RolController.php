<?php

namespace App\Modules\Sistema\Acceso;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RolController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Rol::class);

        $roles = Rol::query()
            ->withCount(['permissions', 'users'])
            ->orderBy('name')
            ->get()
            ->map(fn (Rol $rol) => [
                'id' => $rol->id,
                'nombre' => $rol->name,
                'alcance' => $rol->alcance->etiqueta(),
                'fijo' => $rol->esFijo(),
                'permisos' => $rol->esAdministrador() ? null : $rol->permissions_count,
                'usuarios' => $rol->users_count,
            ]);

        return Inertia::render('sistema/roles/index', [
            'roles' => $roles,
            'puedeCrear' => Gate::allows('create', Rol::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Rol::class);

        return $this->formulario(null);
    }

    public function store(GuardarRolRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $rol = Rol::query()->create([
                'name' => $request->string('name')->trim()->value(),
                'guard_name' => 'web',
                'alcance' => $request->enum('alcance', Alcance::class),
            ]);

            $this->sincronizarPermisos($rol, $request->array('permisos'));
        });

        $this->aviso(__('Rol creado.'));

        return to_route('sistema.roles.index');
    }

    public function edit(Rol $rol): Response
    {
        Gate::authorize('update', $rol);

        return $this->formulario($rol);
    }

    public function update(GuardarRolRequest $request, Rol $rol): RedirectResponse
    {
        DB::transaction(function () use ($request, $rol) {
            $rol->update([
                'name' => $request->string('name')->trim()->value(),
                'alcance' => $request->enum('alcance', Alcance::class),
            ]);

            $this->sincronizarPermisos($rol, $request->array('permisos'));
        });

        $this->aviso(__('Rol actualizado.'));

        return to_route('sistema.roles.index');
    }

    public function destroy(Rol $rol): RedirectResponse
    {
        Gate::authorize('delete', $rol);

        if ($rol->users()->exists()) {
            $this->aviso(__('No se puede eliminar un rol que tiene usuarios. Quítaselo primero.'), 'error');

            return back();
        }

        $rol->delete();

        $this->aviso(__('Rol eliminado.'));

        return to_route('sistema.roles.index');
    }

    private function formulario(?Rol $rol): Response
    {
        return Inertia::render('sistema/roles/form', [
            'rol' => $rol === null ? null : [
                'id' => $rol->id,
                'name' => $rol->name,
                'alcance' => $rol->alcance->value,
                'permisos' => $rol->permissions()->pluck('name'),
            ],
            'catalogo' => CatalogoDePermisos::paraFormulario(),
            'alcances' => array_map(fn (Alcance $alcance) => [
                'valor' => $alcance->value,
                'etiqueta' => $alcance->etiqueta(),
            ], Alcance::cases()),
        ]);
    }

    /**
     * @param  array<int, mixed>  $permisos
     */
    private function sincronizarPermisos(Rol $rol, array $permisos): void
    {
        $antes = $rol->permissions()->pluck('name')->sort()->values()->all();

        // Los permisos de módulos apagados no se ofrecen en el formulario;
        // se conservan para no perderlos si el módulo se vuelve a encender.
        $fueraDelCatalogo = array_values(array_diff($antes, CatalogoDePermisos::asignables()));
        $despues = collect([...$permisos, ...$fueraDelCatalogo])->unique()->sort()->values()->all();

        $rol->syncPermissions($despues);

        if ($antes !== $despues) {
            activity('roles')
                ->performedOn($rol)
                ->event('permisos')
                ->withProperties(['old' => ['permisos' => $antes], 'attributes' => ['permisos' => $despues]])
                ->log('Permisos del rol actualizados');
        }
    }
}
