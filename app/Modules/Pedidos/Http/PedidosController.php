<?php

namespace App\Modules\Pedidos\Http;

use App\Http\Controllers\Controller;
use App\Modules\Pagos\Pago;
use App\Modules\Pedidos\AccionesDelPanel;
use App\Modules\Pedidos\EstadoEnvio;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\PedidoLinea;
use App\Modules\Reportes\Pdf\DocumentosPdf;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use App\Support\Aviso;
use App\Support\ExportarExcel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as RespuestaHttp;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PedidosController extends Controller
{
    public function index(Request $request): Response|StreamedResponse
    {
        Gate::authorize('pedidos.ver');
        $usuario = $this->usuario($request);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'estado_pago' => ['nullable', 'string', 'max:40'],
            'estado_envio' => ['nullable', 'string', 'max:40'],
            'canal' => ['nullable', Rule::in(['legado', 'v2', 'panel'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $q = trim((string) ($filtros['q'] ?? ''));
        $consulta = SucursalDelPanel::limitar($request, $usuario->limitarASucursales(Pedido::query()))
            ->with(['user:id,name,email', 'sucursal:id,nombre', 'estadoPago', 'estadoEnvio', 'vendedor:id,name'])
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w
                ->where('folio', 'like', "%{$q}%")
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))))
            ->when($filtros['estado_pago'] ?? null, fn (Builder $c, string $v) => $c->whereHas('estadoPago', fn (Builder $e) => $e->where('clave', $v)))
            ->when($filtros['estado_envio'] ?? null, fn (Builder $c, string $v) => $c->whereHas('estadoEnvio', fn (Builder $e) => $e->where('clave', $v)))
            ->when($filtros['canal'] ?? null, fn (Builder $c, string $v) => $c->where('canal', $v))
            ->when($filtros['desde'] ?? null, fn (Builder $c, string $v) => $c->where('created_at', '>=', $v.' 00:00:00'))
            ->when($filtros['hasta'] ?? null, fn (Builder $c, string $v) => $c->where('created_at', '<=', $v.' 23:59:59'))
            ->orderByDesc('id');

        if ($request->boolean('exportar')) {
            Gate::authorize('pedidos.exportar');

            return ExportarExcel::descargar('pedidos', ['Folio', 'Fecha', 'Cliente', 'Correo', 'Sucursal', 'Vendedor', 'Total', 'Forma de pago', 'Pago', 'Envío', 'Entrega', 'Canal'], $consulta, fn (Pedido $p) => [
                $p->folio, $p->created_at?->format('Y-m-d H:i'), $p->user->name ?? null, $p->user->email ?? null, $p->sucursal->nombre ?? null,
                $p->vendedor->name ?? null, (float) $p->total, $p->forma_pago, $p->estadoPago->nombre ?? null, $p->estadoEnvio->nombre ?? null,
                $p->tipo_entrega->etiqueta(), $p->canal,
            ]);
        }

        return Inertia::render('pedidos/index', [
            'pedidos' => $consulta->paginate(25)->withQueryString()->through(fn (Pedido $p) => [
                'id' => $p->id,
                'folio' => $p->folio,
                'fecha' => $p->created_at?->toIso8601String(),
                'cliente' => $p->user->name ?? null,
                'correo' => $p->user->email ?? null,
                'sucursal' => $p->sucursal->nombre ?? null,
                'vendedor' => $p->vendedor->name ?? null,
                'total' => (float) $p->total,
                'forma_pago' => $p->forma_pago,
                'estado_pago' => ['clave' => $p->estadoPago->clave ?? null, 'nombre' => $p->estadoPago->nombre ?? null],
                'estado_envio' => ['clave' => $p->estadoEnvio->clave ?? null, 'nombre' => $p->estadoEnvio->nombre ?? null],
                'entrega' => $p->tipo_entrega->etiqueta(),
            ]),
            'filtros' => array_map(fn ($v) => $v ?? '', array_replace(array_fill_keys(['q', 'estado_pago', 'estado_envio', 'canal', 'desde', 'hasta'], null), $filtros)),
            'estados' => $this->estados(),
            'puedeExportar' => $usuario->can('reportes.exportar'),
            'puedeExportarLista' => $usuario->can('pedidos.exportar'),
        ]);
    }

    public function show(Request $request, Pedido $pedido): Response
    {
        Gate::authorize('pedidos.ver');
        $usuario = $this->usuario($request);
        abort_unless($usuario->alcanzaSucursal($pedido->sucursal_id), 404);

        $pedido->load(['lineas', 'user.cliente', 'sucursal', 'estadoPago', 'estadoEnvio', 'vendedor', 'capturadoPor', 'pagos']);

        return Inertia::render('pedidos/show', [
            'pedido' => [
                'id' => $pedido->id,
                'folio' => $pedido->folio,
                'canal' => $pedido->canal,
                'fecha' => $pedido->created_at?->toIso8601String(),
                'cliente' => [
                    'id' => $pedido->user_id,
                    'nombre' => trim(($pedido->user->name ?? '').' '.($pedido->user->cliente->apellidos ?? '')),
                    'correo' => $pedido->user->email ?? null,
                    'numero' => $pedido->user->cliente->numero ?? null,
                    'farmacia' => $pedido->user->cliente->nombre_farmacia ?? null,
                    'telefono' => $pedido->user->cliente->celular ?? $pedido->user->cliente->telefono ?? null,
                ],
                'sucursal' => $pedido->sucursal->nombre ?? null,
                'vendedor' => $pedido->vendedor->name ?? null,
                'capturado_por' => $pedido->capturadoPor?->id !== $pedido->user_id ? $pedido->capturadoPor?->name : null,
                'forma_pago' => $pedido->forma_pago,
                'entrega' => $pedido->tipo_entrega->etiqueta(),
                'comprobante' => $pedido->tipo_comprobante->etiqueta(),
                'estado_pago' => ['clave' => $pedido->estadoPago->clave ?? null, 'nombre' => $pedido->estadoPago->nombre ?? null],
                'estado_envio' => ['id' => $pedido->estado_envio_id, 'clave' => $pedido->estadoEnvio->clave ?? null, 'nombre' => $pedido->estadoEnvio->nombre ?? null],
                'direccion_envio' => $pedido->direccion_envio,
                'datos_facturacion' => $pedido->datos_facturacion,
                'notas' => $pedido->notas,
                'totales' => [
                    'subtotal' => (float) $pedido->subtotal,
                    'descuento' => (float) $pedido->descuento,
                    'iva' => (float) $pedido->iva,
                    'total' => (float) $pedido->total,
                ],
                'lineas' => $pedido->lineas->map(fn (PedidoLinea $l) => [
                    'id' => $l->id,
                    'sku' => $l->sku,
                    'nombre' => $l->nombre,
                    'laboratorio' => $l->laboratorio,
                    'cantidad' => $l->cantidad,
                    'precio_con_iva' => round((float) $l->precio_unitario * (1 + (float) $l->iva_tasa / 100), 2),
                    'promocion' => $l->etiqueta_promocion,
                    'descuento' => (float) $l->descuento,
                    'total' => (float) $l->total,
                ])->values(),
                'pagos' => $pedido->pagos->sortByDesc('id')->map(fn (Pago $p) => [
                    'id' => $p->id,
                    'pasarela' => $p->pasarela->value,
                    'referencia' => $p->referencia_externa,
                    'estado' => $p->estado->value,
                    'monto' => (float) $p->monto,
                    'fecha' => $p->created_at?->toIso8601String(),
                ])->values(),
            ],
            'estadosEnvio' => EstadoEnvio::query()->orderBy('orden')->get(['id', 'clave', 'nombre']),
            'puede' => [
                'editar' => $usuario->can('pedidos.editar'),
                'pagos' => $usuario->can('pagos.editar'),
            ],
        ]);
    }

    public function cambiarEnvio(Request $request, Pedido $pedido, AccionesDelPanel $acciones): RedirectResponse
    {
        Gate::authorize('pedidos.editar');
        abort_unless($this->usuario($request)->alcanzaSucursal($pedido->sucursal_id), 404);

        $datos = $request->validate(['estado_envio_id' => ['required', 'integer', Rule::exists('estados_envio', 'id')]]);
        $acciones->cambiarEnvio($pedido, EstadoEnvio::query()->findOrFail((int) $datos['estado_envio_id']));

        return Aviso::exito('Estado de envío actualizado.');
    }

    public function confirmarPago(Request $request, Pedido $pedido, AccionesDelPanel $acciones): RedirectResponse
    {
        Gate::authorize('pagos.editar');
        $usuario = $this->usuario($request);
        abort_unless($usuario->alcanzaSucursal($pedido->sucursal_id), 404);

        $datos = $request->validate(['referencia' => ['required', 'string', 'max:100']]);

        if (($pedido->estadoPago->clave ?? null) === EstadoPago::PAGADO) {
            return back()->withErrors(['referencia' => 'El pedido ya está pagado.']);
        }

        $acciones->confirmarPago($pedido, $datos['referencia'], $usuario);

        return Aviso::exito('Pago confirmado.');
    }

    public function cancelar(Request $request, Pedido $pedido, AccionesDelPanel $acciones): RedirectResponse
    {
        Gate::authorize('pedidos.editar');
        $usuario = $this->usuario($request);
        abort_unless($usuario->alcanzaSucursal($pedido->sucursal_id), 404);

        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']]);

        try {
            $acciones->cancelar($pedido, $datos['motivo'], $usuario);
        } catch (RuntimeException $error) {
            return back()->withErrors(['motivo' => $error->getMessage()]);
        }

        return Aviso::exito('Pedido cancelado.');
    }

    public function pdf(Request $request, Pedido $pedido, DocumentosPdf $documentos): RespuestaHttp
    {
        Gate::authorize('pedidos.ver');
        abort_unless($this->usuario($request)->alcanzaSucursal($pedido->sucursal_id), 404);

        $documento = $request->query('formato') === 'ticket' ? $documentos->ticket($pedido) : $documentos->pedido($pedido);

        return $documento->stream("pedido-{$pedido->folio}.pdf");
    }

    /**
     * @return array{pago: list<array{clave: string, nombre: string}>, envio: list<array{clave: string, nombre: string}>}
     */
    private function estados(): array
    {
        $opciones = fn (string $modelo) => array_values($modelo::query()->orderBy('orden')->get(['clave', 'nombre'])
            ->map(fn ($e) => ['clave' => (string) $e->clave, 'nombre' => (string) $e->nombre])->all());

        return ['pago' => $opciones(EstadoPago::class), 'envio' => $opciones(EstadoEnvio::class)];
    }
}
