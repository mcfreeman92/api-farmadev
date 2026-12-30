<?php

namespace App\Modules\Clientes\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Clientes\Notificaciones\CuentaRevisada;
use App\Modules\Clientes\Ruta;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Http\LealtadController;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Modulo;
use App\Modules\Pedidos\Pedido;
use App\Modules\Precios\ListaPrecio;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use App\Support\Aviso;
use App\Support\ExportarExcel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Clientes del ecommerce y aprobación de registros (regla 12): los aprueba
 * quien tenga clientes.editar en la sucursal del cliente.
 */
final class ClientesController extends Controller
{
    /** Segmentos de clientes según cómo compran. */
    public const SEGMENTOS = [
        'nuevos' => 'Nuevos (últimos 30 días)',
        'frecuentes' => 'Frecuentes (3+ pedidos en 90 días)',
        'en_riesgo' => 'En riesgo (sin comprar en 60 días)',
        'sin_compras' => 'Nunca han comprado',
    ];

    public function index(Request $request): Response|StreamedResponse
    {
        Gate::authorize('clientes.ver');
        $usuario = $this->usuario($request);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::enum(EstadoCliente::class)],
            'ruta' => ['nullable', 'integer'],
            'segmento' => ['nullable', Rule::in(array_keys(self::SEGMENTOS))],
        ]);
        $q = trim((string) ($filtros['q'] ?? ''));
        $pagados = fn (Builder $p) => $p->whereHas('estadoPago', fn (Builder $e) => $e->whereNotIn('clave', ['cancelado', 'rechazado', 'reembolsado']));

        $consulta = $this->clientes($request)
            ->with(['cliente.ruta:id,nombre', 'cliente.vendedor:id,name', 'sucursal:id,nombre'])
            ->withCount('pedidos')
            ->withMax('pedidos', 'created_at')
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")
                ->orWhereHas('cliente', fn (Builder $k) => $k
                    ->where('numero', 'like', "%{$q}%")
                    ->orWhere('nombre_farmacia', 'like', "%{$q}%")
                    ->orWhere('apellidos', 'like', "%{$q}%")
                    ->orWhere('rfc', 'like', "%{$q}%"))))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $e) => $c->whereHas('cliente', fn (Builder $k) => $k->where('estado', $e)))
            ->when($filtros['ruta'] ?? null, fn (Builder $c, int $r) => $c->whereHas('cliente', fn (Builder $k) => $k->where('ruta_id', $r)))
            ->when($filtros['segmento'] ?? null, fn (Builder $c, string $segmento) => match ($segmento) {
                'nuevos' => $c->where('created_at', '>=', now()->subDays(30)),
                'frecuentes' => $c->whereHas('pedidos', fn (Builder $p) => $pagados($p)->where('created_at', '>=', now()->subDays(90)), '>=', 3),
                'en_riesgo' => $c->whereHas('pedidos', $pagados)->whereDoesntHave('pedidos', fn (Builder $p) => $pagados($p)->where('created_at', '>=', now()->subDays(60))),
                'sin_compras' => $c->whereDoesntHave('pedidos', $pagados),
                default => $c,
            })
            ->orderByRaw('(select estado from clientes where clientes.user_id = users.id) = ? desc', [EstadoCliente::Pendiente->value])
            ->orderByDesc('id');

        if ($request->boolean('exportar')) {
            Gate::authorize('clientes.exportar');

            return ExportarExcel::descargar('clientes', ['Número', 'Nombre', 'Correo', 'Farmacia', 'RFC', 'Celular', 'Sucursal', 'Ruta', 'Vendedor', 'Estado', 'Activo', 'Pedidos', 'Último pedido', 'Registro'], $consulta, fn (User $u) => [
                $u->cliente->numero ?? null, trim($u->name.' '.($u->cliente->apellidos ?? '')), $u->email, $u->cliente->nombre_farmacia ?? null,
                $u->cliente->rfc ?? null, $u->cliente->celular ?? null, $u->sucursal->nombre ?? null, $u->cliente?->ruta?->nombre,
                $u->cliente?->vendedor?->name, $u->cliente->estado->value ?? null, $u->activo, (int) $u->getAttribute('pedidos_count'),
                $u->getAttribute('pedidos_max_created_at'), $u->created_at?->format('Y-m-d'),
            ]);
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $conPuntos = Modulo::Lealtad->activo() && $usuario->can('lealtad.ver');
        $puntos = $conPuntos ? app(Monedero::class)->disponiblesDe(array_map(fn (User $u) => $u->id, $pagina->items())) : [];

        return Inertia::render('clientes/index', [
            'clientes' => $pagina->through(fn (User $u) => [
                'puntos' => $conPuntos ? $puntos[$u->id] ?? 0 : null,
                'id' => $u->id,
                'nombre' => trim($u->name.' '.($u->cliente->apellidos ?? '')),
                'correo' => $u->email,
                'farmacia' => $u->cliente->nombre_farmacia ?? null,
                'numero' => $u->cliente->numero ?? null,
                'sucursal' => $u->sucursal->nombre ?? null,
                'ruta' => $u->cliente?->ruta?->nombre,
                'vendedor' => $u->cliente?->vendedor?->name,
                'estado' => $u->cliente->estado->value ?? EstadoCliente::Pendiente->value,
                'activo' => $u->activo,
                'pedidos' => (int) $u->getAttribute('pedidos_count'),
                'ultimo_pedido' => $u->getAttribute('pedidos_max_created_at'),
                'registrado' => $u->created_at?->toIso8601String(),
            ]),
            'filtros' => ['q' => $q, 'estado' => $filtros['estado'] ?? '', 'ruta' => (string) ($filtros['ruta'] ?? ''), 'segmento' => $filtros['segmento'] ?? ''],
            'segmentos' => array_map(fn (string $valor, string $nombre) => ['valor' => $valor, 'nombre' => $nombre], array_keys(self::SEGMENTOS), self::SEGMENTOS),
            'rutas' => $this->rutas($request),
            'puedeEditar' => $usuario->can('clientes.editar'),
            'puedeExportar' => $usuario->can('clientes.exportar'),
        ]);
    }

    public function show(Request $request, User $cliente): Response
    {
        Gate::authorize('clientes.ver');
        $this->asegurar($request, $cliente);
        $usuario = $this->usuario($request);
        $cliente->load(['cliente', 'sucursal', 'direccionesEnvio', 'datosFacturacion']);

        return Inertia::render('clientes/show', [
            'cliente' => [
                'id' => $cliente->id,
                'nombre' => $cliente->name,
                'correo' => $cliente->email,
                'activo' => $cliente->activo,
                'sucursal_id' => $cliente->sucursal_id,
                'registrado' => $cliente->created_at?->toIso8601String(),
                'numero' => $cliente->cliente?->numero,
                'apellidos' => $cliente->cliente?->apellidos,
                'nombre_farmacia' => $cliente->cliente?->nombre_farmacia,
                'rfc' => $cliente->cliente?->rfc,
                'celular' => $cliente->cliente?->celular,
                'telefono' => $cliente->cliente?->telefono,
                'ruta_id' => $cliente->cliente?->ruta_id,
                'vendedor_id' => $cliente->cliente?->vendedor_id,
                'lista_precio_id' => $cliente->cliente?->lista_precio_id,
                'restringido' => (bool) $cliente->cliente?->restringido,
                'estado' => $cliente->cliente->estado->value ?? EstadoCliente::Pendiente->value,
                'aprobado_en' => $cliente->cliente?->aprobado_en?->toIso8601String(),
                'direcciones' => $cliente->direccionesEnvio->map(fn ($d) => [
                    'id' => $d->id,
                    'texto' => collect([$d->calle, $d->numero_exterior, $d->colonia, $d->codigo_postal, $d->ciudad, $d->estado])->filter()->implode(', '),
                ])->values(),
                'facturacion' => $cliente->datosFacturacion->map(fn ($f) => [
                    'id' => $f->id,
                    'texto' => $f->razon_social.' · '.$f->rfc,
                ])->values(),
            ],
            'pedidos' => Pedido::query()->where('user_id', $cliente->id)->with(['estadoPago', 'estadoEnvio'])->latest('id')->limit(10)->get()
                ->map(fn (Pedido $p) => [
                    'id' => $p->id,
                    'folio' => $p->folio,
                    'fecha' => $p->created_at?->toIso8601String(),
                    'total' => (float) $p->total,
                    'estado_pago' => ['clave' => $p->estadoPago->clave ?? null, 'nombre' => $p->estadoPago->nombre ?? null],
                ])->values(),
            'sucursales' => SucursalDelPanel::opciones($usuario),
            'rutas' => $this->rutas($request),
            'vendedores' => $this->vendedores($usuario),
            'listas' => Modulo::Precios->activo() && $usuario->can('precios.editar') ? ListaPrecio::query()->where('activa', true)->orderBy('nombre')->get(['id', 'nombre'])->toArray() : [],
            'puedeEditar' => $usuario->can('clientes.editar'),
            'lealtad' => $this->lealtad($cliente, $usuario),
        ]);
    }

    /**
     * @return array{bolsas: list<array{id: int, nombre: string, disponibles: int, pendientes: int}>, movimientos: list<array<string, mixed>>, puedeAjustar: bool}|null
     */
    private function lealtad(User $cliente, User $usuario): ?array
    {
        if (! Modulo::Lealtad->activo() || ! $usuario->can('lealtad.ver')) {
            return null;
        }

        $saldos = app(Monedero::class)->saldos($cliente->id);

        return [
            'bolsas' => array_values(Bolsa::query()->where('activa', true)->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Bolsa $b) => [
                    'id' => $b->id,
                    'nombre' => $b->nombre,
                    'disponibles' => (int) ($saldos[$b->id]['available'] ?? 0),
                    'pendientes' => (int) ($saldos[$b->id]['pending'] ?? 0),
                ])->all()),
            'movimientos' => array_values(Movimiento::query()->where('user_id', $cliente->id)->with(['bolsa:id,nombre', 'campana:id,nombre'])->latest('id')->limit(30)->get()
                ->map(fn (Movimiento $m) => [
                    'id' => $m->id,
                    'fecha' => $m->created_at?->toIso8601String(),
                    'bolsa' => $m->bolsa->nombre,
                    'tipo' => LealtadController::TIPOS[$m->tipo->value],
                    'estado' => LealtadController::ESTADOS[$m->estado->value],
                    'puntos' => $m->puntos,
                    'pedido_id' => $m->pedido_id,
                    'campana' => $m->campana?->nombre,
                    'notas' => $m->notas,
                    'vence' => $m->vence_el?->toDateString(),
                ])->all()),
            'puedeAjustar' => $usuario->can('lealtad.editar') && $usuario->tieneAlcanceGlobal(),
        ];
    }

    public function update(Request $request, User $cliente): RedirectResponse
    {
        Gate::authorize('clientes.editar');
        $this->asegurar($request, $cliente);
        $usuario = $this->usuario($request);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($cliente->id)],
            'sucursal_id' => ['required', 'integer', Rule::exists('sucursales', 'id')],
            'numero' => ['nullable', 'string', 'max:50', Rule::unique('clientes', 'numero')->ignore($cliente->id, 'user_id')],
            'apellidos' => ['nullable', 'string', 'max:255'],
            'nombre_farmacia' => ['nullable', 'string', 'max:255'],
            'rfc' => ['nullable', 'string', 'max:13'],
            'celular' => ['nullable', 'string', 'max:20'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'ruta_id' => ['nullable', 'integer', Rule::in([...array_column($this->rutas($request), 'id'), $cliente->cliente?->ruta_id])],
            'vendedor_id' => ['nullable', 'integer', Rule::in(array_column($this->vendedores($usuario), 'id'))],
            'lista_precio_id' => ['nullable', 'integer', Rule::exists('listas_precios', 'id')],
            'restringido' => ['boolean'],
            'activo' => ['boolean'],
        ]);

        abort_unless($usuario->alcanzaSucursal((int) $datos['sucursal_id']), 403);

        $lista = $usuario->can('precios.editar') ? ($datos['lista_precio_id'] ?? null) : $cliente->cliente?->lista_precio_id;

        DB::transaction(function () use ($cliente, $datos, $lista) {
            $cliente->forceFill([
                'name' => $datos['nombre'],
                'email' => $datos['correo'],
                'sucursal_id' => (int) $datos['sucursal_id'],
                'activo' => (bool) ($datos['activo'] ?? $cliente->activo),
            ])->save();

            Cliente::query()->updateOrCreate(['user_id' => $cliente->id], [
                'numero' => $datos['numero'] ?? null,
                'apellidos' => $datos['apellidos'] ?? null,
                'nombre_farmacia' => $datos['nombre_farmacia'] ?? null,
                'rfc' => isset($datos['rfc']) ? mb_strtoupper($datos['rfc']) : null,
                'celular' => $datos['celular'] ?? null,
                'telefono' => $datos['telefono'] ?? null,
                'ruta_id' => $datos['ruta_id'] ?? null,
                'vendedor_id' => $datos['vendedor_id'] ?? null,
                'lista_precio_id' => $lista,
                'restringido' => (bool) ($datos['restringido'] ?? false),
            ]);

            if (! $cliente->activo) {
                $cliente->tokens()->delete();
            }
        });

        return Aviso::exito('Cliente guardado.');
    }

    public function revisar(Request $request, User $cliente): RedirectResponse
    {
        Gate::authorize('clientes.editar');
        $this->asegurar($request, $cliente);

        $datos = $request->validate([
            'decision' => ['required', Rule::in(['aprobar', 'rechazar'])],
            'motivo' => ['nullable', 'string', 'max:500'],
        ]);
        $aprobar = $datos['decision'] === 'aprobar';

        Cliente::query()->updateOrCreate(['user_id' => $cliente->id], [
            'estado' => $aprobar ? EstadoCliente::Aprobado : EstadoCliente::Rechazado,
            'aprobado_por' => $this->usuario($request)->id,
            'aprobado_en' => now(),
        ]);

        $cliente->notify(new CuentaRevisada($aprobar, $datos['motivo'] ?? null));

        return Aviso::exito($aprobar ? 'Cliente aprobado; ya puede comprar.' : 'Registro rechazado.');
    }

    /**
     * @return Builder<User>
     */
    private function clientes(Request $request): Builder
    {
        $consulta = User::query()->role('Cliente');

        return SucursalDelPanel::limitar($request, $this->usuario($request)->limitarASucursales($consulta));
    }

    private function asegurar(Request $request, User $cliente): void
    {
        abort_unless($cliente->esCliente() && $this->usuario($request)->alcanzaSucursal($cliente->sucursal_id), 404);
    }

    /**
     * @return list<array{id: int, nombre: string}>
     */
    private function rutas(Request $request): array
    {
        $sucursal = SucursalDelPanel::id($request);

        return array_values(Ruta::query()
            ->where('activa', true)
            ->when($sucursal !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('sucursal_id')->orWhere('sucursal_id', $sucursal)))
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn (Ruta $r) => ['id' => $r->id, 'nombre' => $r->nombre])
            ->all());
    }

    /**
     * Quien puede comprar a nombre de clientes, en lo que ve el usuario.
     *
     * @return list<array{id: int, nombre: string}>
     */
    private function vendedores(User $usuario): array
    {
        return array_values($usuario->limitarASucursales(User::query()->internos()->where('activo', true))
            ->get(['id', 'name', 'sucursal_id', 'activo'])
            ->filter(fn (User $u) => $u->puedeOperarComoClientes())
            ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->name])
            ->values()
            ->all());
    }
}
