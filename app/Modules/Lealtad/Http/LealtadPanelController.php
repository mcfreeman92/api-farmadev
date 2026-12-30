<?php

namespace App\Modules\Lealtad\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\CanjeHistorial;
use App\Modules\Lealtad\EstadoCanje;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\PedidoRevisado;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\PremioExistencia;
use App\Modules\Lealtad\Servicios\Acumulacion;
use App\Modules\Lealtad\Servicios\ErrorDeLealtad;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Lealtad\Servicios\ResumenDeLealtad;
use App\Modules\Lealtad\TipoMovimiento;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lealtad en el panel: resumen por bolsa, canjes por atender, existencias de
 * premios por sucursal y ajustes manuales de puntos.
 */
final class LealtadPanelController extends Controller
{
    /**
     * Resumen y reporte por bolsa, y pedidos que esperan decisión.
     */
    public function resumen(Request $request, ResumenDeLealtad $resumen): Response
    {
        Gate::authorize('lealtad.ver');
        $usuario = $this->usuario($request);
        abort_unless($usuario->tieneAlcanceGlobal(), 403);

        $porRevisar = PedidoRevisado::query()
            ->where('requiere_revision', true)
            ->with(['pedido.user:id,name', 'pedido.sucursal:id,nombre'])
            ->orderByDesc('pedido_id')
            ->limit(50)
            ->get();
        $puntos = Movimiento::query()
            ->whereIn('pedido_id', $porRevisar->pluck('pedido_id'))
            ->where('tipo', TipoMovimiento::Acumulacion)
            ->groupBy('pedido_id')
            ->select('pedido_id', DB::raw('SUM(puntos) as total'))
            ->pluck('total', 'pedido_id');

        return Inertia::render('lealtad/resumen', [
            'bolsas' => $resumen->porBolsa(),
            'porRevisar' => $porRevisar->map(fn (PedidoRevisado $r) => [
                'id' => $r->pedido_id,
                'folio' => $r->pedido->folio,
                'cliente' => $r->pedido->user->name ?? null,
                'sucursal' => $r->pedido->sucursal->nombre ?? null,
                'fecha' => $r->pedido->created_at?->toIso8601String(),
                'total' => (float) $r->pedido->total,
                'puntos' => (int) ($puntos[$r->pedido_id] ?? 0),
            ])->values(),
            'puedeEditar' => $usuario->can('lealtad.editar'),
        ]);
    }

    /**
     * Un pedido pagado sin cobro verificado: se acreditan sus puntos o se cancelan.
     */
    public function decidirPedido(Request $request, Pedido $pedido, Acumulacion $acumulacion): RedirectResponse
    {
        $this->soloAdministracion($request);
        $datos = $request->validate(['decision' => ['required', Rule::in(['aprobar', 'rechazar'])]]);
        abort_unless(PedidoRevisado::query()->where('pedido_id', $pedido->id)->where('requiere_revision', true)->exists(), 404);

        if ($datos['decision'] === 'aprobar') {
            $acumulacion->acreditarPedido($pedido);
            $this->aviso("Puntos del pedido {$pedido->folio} acreditados.");
        } else {
            $acumulacion->cancelarPedido($pedido);
            $this->aviso("Puntos del pedido {$pedido->folio} cancelados.");
        }

        return back();
    }

    public function canjes(Request $request): Response
    {
        Gate::authorize('lealtad.ver');
        $usuario = $this->usuario($request);
        $estado = $request->validate(['estado' => ['nullable', Rule::enum(EstadoCanje::class)]])['estado'] ?? '';

        $pagina = SucursalDelPanel::limitar($request, $usuario->limitarASucursales(Canje::query()))
            ->with(['premio:id,nombre', 'bolsa:id,nombre', 'user:id,name,email', 'sucursal:id,nombre'])
            ->when($estado !== '', fn (Builder $c) => $c->where('estado', $estado))
            ->orderByRaw("estado = 'solicitado' desc")
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Canje $c) => [
                'id' => $c->id,
                'folio' => $c->folio,
                'fecha' => $c->created_at?->toIso8601String(),
                'cliente' => $c->user->name ?? null,
                'correo' => $c->user->email ?? null,
                'sucursal' => $c->sucursal->nombre ?? null,
                'premio' => $c->premio->nombre ?? null,
                'bolsa' => $c->bolsa->nombre ?? null,
                'puntos' => $c->puntos,
                'estado' => $c->estado->value,
                'estado_nombre' => $c->estado->nombre(),
                'siguientes' => $this->siguientes($c, $usuario),
            ]);

        return Inertia::render('lealtad/canjes', [
            'canjes' => $pagina,
            'estado' => $estado,
            'estados' => array_map(fn (EstadoCanje $e) => ['valor' => $e->value, 'nombre' => $e->nombre()], EstadoCanje::cases()),
            'puedeEditar' => $usuario->can('lealtad.editar'),
        ]);
    }

    public function verCanje(Request $request, Canje $canje): Response
    {
        Gate::authorize('lealtad.ver');
        $usuario = $this->usuario($request);
        abort_unless($usuario->alcanzaSucursal($canje->sucursal_id), 404);
        $canje->load(['premio', 'bolsa', 'user.cliente', 'sucursal', 'historial.user']);

        return Inertia::render('lealtad/canje', [
            'canje' => [
                'id' => $canje->id,
                'folio' => $canje->folio,
                'fecha' => $canje->created_at?->toIso8601String(),
                'cliente' => $canje->user->name ?? null,
                'cliente_id' => $canje->user_id,
                'farmacia' => $canje->user->cliente->nombre_farmacia ?? null,
                'correo' => $canje->user->email ?? null,
                'sucursal' => $canje->sucursal->nombre ?? null,
                'premio' => $canje->premio->nombre,
                'entrega' => $canje->premio->entrega,
                'bolsa' => $canje->bolsa->nombre,
                'puntos' => $canje->puntos,
                'notas' => $canje->notas,
                'estado' => $canje->estado->value,
                'estado_nombre' => $canje->estado->nombre(),
                'siguientes' => $this->siguientes($canje, $usuario),
                'historial' => $canje->historial->sortBy('id')->map(fn (CanjeHistorial $h) => [
                    'id' => $h->id,
                    'estado' => $h->estado_nuevo,
                    'estado_nombre' => EstadoCanje::from($h->estado_nuevo)->nombre(),
                    'quien' => $h->user->name ?? null,
                    'notas' => $h->notas,
                    'fecha' => $h->created_at?->toIso8601String(),
                ])->values(),
            ],
            'puedeEditar' => $usuario->can('lealtad.editar'),
            'puedeVerCliente' => $usuario->can('clientes.ver'),
        ]);
    }

    public function cambiarCanje(Request $request, Canje $canje, Monedero $monedero): RedirectResponse
    {
        Gate::authorize('lealtad.editar');
        $usuario = $this->usuario($request);
        abort_unless($usuario->alcanzaSucursal($canje->sucursal_id), 404);

        $datos = $request->validate([
            'estado' => ['required', Rule::enum(EstadoCanje::class)],
            'notas' => ['nullable', 'string', 'max:500'],
        ]);
        $nuevo = EstadoCanje::from($datos['estado']);
        abort_unless($usuario->tieneAlcanceGlobal() || $nuevo->loMarcaUnaSucursal(), 403);

        try {
            $monedero->cambiarEstado($canje, $nuevo, $usuario, $datos['notas'] ?? null);
        } catch (ErrorDeLealtad $error) {
            $this->aviso($error->getMessage(), 'error');

            return back();
        }

        $this->aviso('Canje '.$canje->folio.': '.$nuevo->nombre().'.');

        return back();
    }

    public function existencias(Request $request, Premio $premio): Response
    {
        Gate::authorize('lealtad.ver');
        $usuario = $this->usuario($request);
        $actuales = PremioExistencia::query()->where('premio_id', $premio->id)->get()->keyBy('sucursal_id');

        return Inertia::render('lealtad/existencias', [
            'premio' => ['id' => $premio->id, 'nombre' => $premio->nombre, 'puntos' => $premio->puntos],
            'filas' => array_map(fn (array $s) => [
                'sucursal_id' => $s['id'],
                'sucursal' => $s['nombre'],
                'existencia' => (string) ($actuales->get($s['id'])->existencia ?? ''),
                'apartados' => (int) ($actuales->get($s['id'])->apartados ?? 0),
            ], SucursalDelPanel::opciones($usuario)),
            'puedeEditar' => $usuario->can('lealtad.editar') && $usuario->tieneAlcanceGlobal(),
        ]);
    }

    /**
     * Existencias por sucursal. Vacío quita la sucursal: sus clientes ya no
     * ven el premio. Nunca queda por debajo de lo apartado por canjes abiertos.
     */
    public function guardarExistencias(Request $request, Premio $premio): RedirectResponse
    {
        $this->soloAdministracion($request);
        $datos = $request->validate([
            'filas' => ['required', 'array'],
            'filas.*.sucursal_id' => ['required', 'integer', 'distinct', Rule::exists('sucursales', 'id')],
            'filas.*.existencia' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($datos, $premio) {
            $actuales = PremioExistencia::query()->where('premio_id', $premio->id)->lockForUpdate()->get()->keyBy('sucursal_id');

            foreach ($datos['filas'] as $i => $fila) {
                $actual = $actuales->get((int) $fila['sucursal_id']);
                $nueva = $fila['existencia'] ?? null;
                $apartados = $actual->apartados ?? 0;

                if ($apartados > 0 && (int) $nueva < $apartados) {
                    throw ValidationException::withMessages(["filas.{$i}.existencia" => "Hay {$apartados} apartados en canjes abiertos; no puede quedar por debajo."]);
                }

                if ($nueva === null) {
                    $actual?->delete();

                    continue;
                }

                PremioExistencia::query()->updateOrCreate(
                    ['premio_id' => $premio->id, 'sucursal_id' => (int) $fila['sucursal_id']],
                    ['existencia' => (int) $nueva],
                );
            }
        });

        $this->aviso('Existencias guardadas.');

        return back();
    }

    public function ajustar(Request $request, User $cliente, Monedero $monedero): RedirectResponse
    {
        $usuario = $this->soloAdministracion($request);
        abort_unless($cliente->esCliente(), 404);

        $datos = $request->validate([
            'bolsa_id' => ['required', 'integer', Rule::exists('lealtad_bolsas', 'id')],
            'puntos' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'motivo' => ['required', 'string', 'max:255'],
            'dias_vigencia' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        try {
            $monedero->ajustar($cliente, Bolsa::query()->findOrFail((int) $datos['bolsa_id']), (int) $datos['puntos'], $datos['motivo'], $usuario, isset($datos['dias_vigencia']) ? (int) $datos['dias_vigencia'] : null);
        } catch (ErrorDeLealtad $error) {
            $this->aviso($error->getMessage(), 'error');

            return back();
        }

        $this->aviso('Puntos ajustados.');

        return back();
    }

    /**
     * El programa de puntos lo maneja quien ve todas las sucursales; quien
     * tiene una sola solo prepara y entrega sus canjes (como en Luin).
     */
    private function soloAdministracion(Request $request): User
    {
        Gate::authorize('lealtad.editar');
        $usuario = $this->usuario($request);
        abort_unless($usuario->tieneAlcanceGlobal(), 403);

        return $usuario;
    }

    /**
     * @return list<array{clave: string, nombre: string}>
     */
    private function siguientes(Canje $canje, User $usuario): array
    {
        $estados = array_map(EstadoCanje::from(...), Monedero::FLUJO[$canje->estado->value]);

        return array_values(array_map(
            fn (EstadoCanje $e) => ['clave' => $e->value, 'nombre' => $e->nombre()],
            array_filter($estados, fn (EstadoCanje $e) => $usuario->tieneAlcanceGlobal() || $e->loMarcaUnaSucursal()),
        ));
    }
}
