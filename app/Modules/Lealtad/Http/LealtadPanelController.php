<?php

namespace App\Modules\Lealtad\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\EstadoCanje;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\PremioExistencia;
use App\Modules\Lealtad\Servicios\ErrorDeLealtad;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lealtad en el panel: canjes por atender, existencias de premios por
 * sucursal y ajustes manuales de puntos.
 */
final class LealtadPanelController extends Controller
{
    private const NOMBRES = [
        'solicitado' => 'Solicitado', 'aprobado' => 'Aprobado', 'en_preparacion' => 'En preparación',
        'entregado' => 'Entregado', 'cancelado' => 'Cancelado', 'rechazado' => 'Rechazado',
    ];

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
                'estado_nombre' => self::NOMBRES[$c->estado->value],
                'siguientes' => array_map(fn (string $s) => ['clave' => $s, 'nombre' => self::NOMBRES[$s]], Monedero::FLUJO[$c->estado->value]),
            ]);

        return Inertia::render('lealtad/canjes', [
            'canjes' => $pagina,
            'estado' => $estado,
            'estados' => array_map(fn (string $clave, string $nombre) => ['valor' => $clave, 'nombre' => $nombre], array_keys(self::NOMBRES), self::NOMBRES),
            'puedeEditar' => $usuario->can('lealtad.editar'),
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

        try {
            $monedero->cambiarEstado($canje, EstadoCanje::from($datos['estado']), $usuario, $datos['notas'] ?? null);
        } catch (ErrorDeLealtad $error) {
            $this->aviso($error->getMessage(), 'error');

            return back();
        }

        $this->aviso('Canje '.$canje->folio.': '.self::NOMBRES[$datos['estado']].'.');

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
                'existencia' => (string) ($actuales->get($s['id'])->existencia ?? 0),
                'apartados' => (int) ($actuales->get($s['id'])->apartados ?? 0),
            ], SucursalDelPanel::opciones($usuario)),
            'puedeEditar' => $usuario->can('lealtad.editar'),
        ]);
    }

    public function guardarExistencias(Request $request, Premio $premio): RedirectResponse
    {
        Gate::authorize('lealtad.editar');
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'filas' => ['required', 'array'],
            'filas.*.sucursal_id' => ['required', 'integer', 'distinct', Rule::exists('sucursales', 'id')],
            'filas.*.existencia' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($datos, $premio, $usuario) {
            foreach ($datos['filas'] as $fila) {
                if ($usuario->alcanzaSucursal((int) $fila['sucursal_id'])) {
                    PremioExistencia::query()->updateOrCreate(
                        ['premio_id' => $premio->id, 'sucursal_id' => (int) $fila['sucursal_id']],
                        ['existencia' => (int) $fila['existencia']],
                    );
                }
            }
        });

        $this->aviso('Existencias guardadas.');

        return back();
    }

    public function ajustar(Request $request, User $cliente, Monedero $monedero): RedirectResponse
    {
        Gate::authorize('lealtad.editar');
        $usuario = $this->usuario($request);
        abort_unless($cliente->esCliente() && $usuario->alcanzaSucursal($cliente->sucursal_id), 404);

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
}
