<?php

namespace App\Modules\ApiV2\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiV2\Formato;
use App\Modules\ApiV2\Paginado;
use App\Modules\ApiV2\Problema;
use App\Modules\Pedidos\Pedido;
use App\Modules\Reportes\Pdf\DocumentosPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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
            ->with(['lineas', 'sucursal', 'estadoPago', 'estadoEnvio'])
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
     * @return Builder<Pedido>
     */
    private function pedidos(Request $request): Builder
    {
        $cliente = $request->user();
        abort_unless($cliente instanceof User, 401);

        return Pedido::query()->where('user_id', $cliente->id);
    }
}
