<?php

namespace App\Modules\ApiV2\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiV2\Formato;
use App\Modules\ApiV2\Paginado;
use App\Modules\ApiV2\Problema;
use App\Modules\Pedidos\Calificacion;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Facturacion;
use App\Modules\Pedidos\Pedido;
use App\Modules\Reportes\Pdf\DocumentosPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PedidosController extends Controller
{
    public function __construct(private readonly Formato $formato) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'estado_pago' => ['nullable', 'string', 'max:40'],
            'estado_envio' => ['nullable', 'string', 'max:40'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'pagina' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagina = $this->pedidos($request)
            ->with(['lineas', 'sucursal', 'estadoPago', 'estadoEnvio', 'calificacion', 'solicitudFactura'])
            ->when($request->filled('estado_pago'), fn (Builder $q) => $q->whereHas('estadoPago', fn (Builder $e) => $e->where('clave', $request->string('estado_pago')->value())))
            ->when($request->filled('estado_envio'), fn (Builder $q) => $q->whereHas('estadoEnvio', fn (Builder $e) => $e->where('clave', $request->string('estado_envio')->value())))
            ->when($request->filled('desde'), fn (Builder $q) => $q->where('created_at', '>=', $request->date('desde', 'Y-m-d')?->startOfDay()))
            ->when($request->filled('hasta'), fn (Builder $q) => $q->where('created_at', '<=', $request->date('hasta', 'Y-m-d')?->endOfDay()))
            ->orderByDesc('id')
            ->paginate(Paginado::porPagina($request), ['*'], 'pagina');

        return Paginado::respuesta($pagina, array_values($pagina->getCollection()->map($this->formato->pedido(...))->all()));
    }

    public function show(Request $request, string $folio): JsonResponse
    {
        $pedido = $this->pedidos($request)->where('folio', $folio)->first();

        return $pedido instanceof Pedido
            ? response()->json($this->formato->pedido($pedido))
            : Problema::respuesta(404, 'no-encontrado', 'No encontramos ese pedido.');
    }

    public function pdf(Request $request, string $folio, DocumentosPdf $documentos): Response|JsonResponse
    {
        $pedido = $this->pedidos($request)->where('folio', $folio)->first();

        if (! $pedido instanceof Pedido) {
            return Problema::respuesta(404, 'no-encontrado', 'No encontramos ese pedido.');
        }

        $documento = $request->query('formato') === 'ticket' ? $documentos->ticket($pedido) : $documentos->pedido($pedido);

        return $documento->stream("pedido-{$pedido->folio}.pdf");
    }

    /**
     * El cliente califica un pedido pagado o entregado (una vez; puede
     * corregirla).
     */
    public function calificar(Request $request, string $folio): JsonResponse
    {
        $pedido = $this->pedidos($request)->with(['estadoPago', 'estadoEnvio'])->where('folio', $folio)->first();

        if (! $pedido instanceof Pedido) {
            return Problema::respuesta(404, 'no-encontrado', 'No encontramos ese pedido.');
        }

        if (($pedido->estadoPago->clave ?? null) !== EstadoPago::PAGADO && ($pedido->estadoEnvio->clave ?? null) !== 'entregado') {
            return Problema::respuesta(422, 'pedido-sin-entregar', 'Podrás calificar el pedido cuando esté pagado o entregado.');
        }

        $datos = $request->validate([
            'estrellas' => ['required', 'integer', 'between:1,5'],
            'comentario' => ['nullable', 'string', 'max:1000'],
        ]);

        Calificacion::query()->updateOrCreate(
            ['pedido_id' => $pedido->id],
            ['user_id' => $pedido->user_id, 'estrellas' => (int) $datos['estrellas'], 'comentario' => $datos['comentario'] ?? null],
        );

        return response()->json($this->formato->pedido($pedido->fresh() ?? $pedido));
    }

    /**
     * El cliente pide factura de un pedido pagado.
     */
    public function solicitarFactura(Request $request, string $folio, Facturacion $facturacion): JsonResponse
    {
        $pedido = $this->pedidos($request)->with('estadoPago')->where('folio', $folio)->first();

        if (! $pedido instanceof Pedido) {
            return Problema::respuesta(404, 'no-encontrado', 'No encontramos ese pedido.');
        }

        if (($pedido->estadoPago->clave ?? null) !== EstadoPago::PAGADO) {
            return Problema::respuesta(422, 'pedido-sin-pagar', 'La factura se pide cuando el pedido está pagado.');
        }

        if ($pedido->datos_facturacion === null) {
            return Problema::respuesta(422, 'facturacion-invalida', 'El pedido no tiene datos de facturación.');
        }

        $datos = $request->validate(['notas' => ['nullable', 'string', 'max:500']]);
        $facturacion->solicitar($pedido, $datos['notas'] ?? null);

        return response()->json($this->formato->pedido($pedido->fresh() ?? $pedido), 201);
    }

    public function factura(Request $request, string $folio, string $tipo): StreamedResponse|JsonResponse
    {
        $pedido = $this->pedidos($request)->with('solicitudFactura')->where('folio', $folio)->first();
        $solicitud = $pedido?->solicitudFactura;
        $ruta = $tipo === 'xml' ? $solicitud?->archivo_xml : $solicitud?->archivo_pdf;

        if ($ruta === null || $solicitud?->estado !== 'emitida' || ! Storage::disk(Facturacion::DISCO)->exists($ruta)) {
            return Problema::respuesta(404, 'no-encontrado', 'Esa factura no está disponible.');
        }

        return Storage::disk(Facturacion::DISCO)->download($ruta, 'factura-'.$folio.'.'.$tipo);
    }

    /**
     * @return Builder<Pedido>
     */
    private function pedidos(Request $request): Builder
    {
        $cliente = $request->user();
        abort_unless($cliente instanceof User, 401);

        return Pedido::query()->where('user_id', $cliente->id);
    }
}
