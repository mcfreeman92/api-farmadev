<?php

namespace App\Modules\Pedidos\Http;

use App\Http\Controllers\Controller;
use App\Modules\Pedidos\Facturacion;
use App\Modules\Pedidos\SolicitudFactura;
use App\Modules\Sistema\Panel\SucursalDelPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bandeja de solicitudes de facturación.
 */
final class FacturacionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('facturacion.ver');
        $usuario = $this->usuario($request);
        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(SolicitudFactura::ESTADOS))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $estado = $filtros['estado'] ?? 'pendiente';
        $q = trim((string) ($filtros['q'] ?? ''));

        $solicitudes = SucursalDelPanel::limitar($request, $usuario->limitarASucursales(SolicitudFactura::query()))
            ->with(['pedido:id,folio,total,created_at', 'user:id,name,email', 'sucursal:id,nombre'])
            ->where('estado', $estado)
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w
                ->whereHas('pedido', fn (Builder $p) => $p->where('folio', 'like', "%{$q}%"))
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))))
            ->oldest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (SolicitudFactura $s) => [
                'id' => $s->id,
                'pedido_id' => $s->pedido_id,
                'folio' => $s->pedido->folio ?? '',
                'total' => (float) ($s->pedido->total ?? 0),
                'fecha' => $s->created_at?->toIso8601String(),
                'cliente' => $s->user->name ?? '',
                'correo' => $s->user->email ?? '',
                'sucursal' => $s->sucursal->nombre ?? null,
                'datos' => $s->datos_facturacion,
                'notas' => $s->notas_cliente,
                'estado' => $s->estado,
                'respuesta' => $s->respuesta,
                'folio_fiscal' => $s->folio_fiscal,
                'tiene_pdf' => $s->archivo_pdf !== null,
                'tiene_xml' => $s->archivo_xml !== null,
            ]);

        return Inertia::render('facturacion/index', [
            'solicitudes' => $solicitudes,
            'estado' => $estado,
            'q' => $q,
            'estados' => array_map(fn ($v, $n) => ['valor' => $v, 'nombre' => $n], array_keys(SolicitudFactura::ESTADOS), SolicitudFactura::ESTADOS),
            'puedeEditar' => $usuario->can('facturacion.editar'),
        ]);
    }

    public function atender(Request $request, SolicitudFactura $solicitud, Facturacion $facturacion): RedirectResponse
    {
        Gate::authorize('facturacion.editar');
        $usuario = $this->usuario($request);
        abort_unless($usuario->alcanzaSucursal($solicitud->sucursal_id), 404);

        $datos = $request->validate([
            'estado' => ['required', Rule::in(['emitida', 'rechazada'])],
            'respuesta' => ['nullable', 'string', 'max:1000', 'required_if:estado,rechazada'],
            'folio_fiscal' => ['nullable', 'string', 'max:60'],
            'pdf' => ['nullable', 'file', 'mimes:pdf', 'max:5120', 'required_if:estado,emitida'],
            'xml' => ['nullable', 'file', 'mimes:xml', 'max:2048'],
        ]);

        $facturacion->atender($solicitud, $datos['estado'], $usuario, $datos['respuesta'] ?? null, $datos['folio_fiscal'] ?? null, $request->file('pdf'), $request->file('xml'));
        $this->aviso($datos['estado'] === 'emitida' ? 'Factura enviada al cliente.' : 'Se avisó al cliente que no se emitió.');

        return back();
    }

    public function archivo(Request $request, SolicitudFactura $solicitud, string $tipo): StreamedResponse
    {
        Gate::authorize('facturacion.ver');
        abort_unless($this->usuario($request)->alcanzaSucursal($solicitud->sucursal_id), 404);
        $ruta = $tipo === 'xml' ? $solicitud->archivo_xml : $solicitud->archivo_pdf;
        abort_if($ruta === null || ! Storage::disk(Facturacion::DISCO)->exists($ruta), 404);

        return Storage::disk(Facturacion::DISCO)->download($ruta, ($solicitud->pedido->folio ?? 'factura').'.'.($tipo === 'xml' ? 'xml' : 'pdf'));
    }
}
