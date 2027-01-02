<?php

namespace App\Modules\Clientes\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Clientes\Cuentas\GestionaCuentas;
use App\Modules\Sistema\Acceso\RolFijo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consultores: cuentas que solo entran a la tienda y nunca hacen pedidos.
 */
final class ConsultoresController extends Controller
{
    use GestionaCuentas;

    public function index(Request $request): Response
    {
        Gate::authorize('consultores.ver');
        $usuario = $this->usuario($request);
        $q = $request->string('q')->trim()->value();

        return Inertia::render('consultores/index', [
            'consultores' => $this->cuentas($request)
                ->with('sucursal:id,nombre')
                ->withMax('tokens', 'last_used_at')
                ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
                ->orderBy('name')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (User $u) => [
                    'id' => $u->id,
                    'nombre' => $u->name,
                    'correo' => $u->email,
                    'sucursal' => $u->sucursal?->nombre,
                    'activo' => $u->activo,
                    'ultimo_uso' => $u->getAttribute('tokens_max_last_used_at'),
                ]),
            'filtros' => ['q' => $q],
            'puede' => [
                'crear' => $usuario->can('consultores.crear'),
                'editar' => $usuario->can('consultores.editar'),
                'eliminar' => $usuario->can('consultores.eliminar'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('consultores.crear');

        return Inertia::render('consultores/form', $this->datosDelFormulario($request, null));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('consultores.crear');
        $this->guardarCuenta($request, null);
        $this->aviso('Consultor creado. Ya puede entrar a la tienda.');

        return to_route('consultores.index');
    }

    public function edit(Request $request, User $consultor): Response
    {
        Gate::authorize('consultores.editar');
        $this->asegurarCuenta($request, $consultor);

        return Inertia::render('consultores/form', $this->datosDelFormulario($request, $consultor));
    }

    public function update(Request $request, User $consultor): RedirectResponse
    {
        Gate::authorize('consultores.editar');
        $this->asegurarCuenta($request, $consultor);
        $this->guardarCuenta($request, $consultor);
        $this->aviso('Consultor guardado.');

        return to_route('consultores.index');
    }

    public function cambiarEstado(Request $request, User $consultor): RedirectResponse
    {
        Gate::authorize('consultores.eliminar');
        $this->asegurarCuenta($request, $consultor);
        $this->alternarCuenta($consultor);
        $this->aviso($consultor->activo ? 'Consultor activado.' : 'Consultor desactivado.');

        return back();
    }

    protected function rolDeLasCuentas(): RolFijo
    {
        return RolFijo::Consultor;
    }
}
