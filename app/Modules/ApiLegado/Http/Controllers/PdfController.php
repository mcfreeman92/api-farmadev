<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\ContextoCliente;
use App\Modules\Pedidos\Pedido;
use App\Modules\Reportes\Pdf\DocumentosPdf;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * PDFs para el cliente: su pedido, el catálogo de precios y el de ofertas
 * de su sucursal.
 */
final class PdfController extends Controller
{
    public function __construct(private readonly DocumentosPdf $documentos) {}

    public function pedido(Request $request, string $id): Response|JsonResponse
    {
        $cliente = $request->user();
        abort_unless($cliente instanceof User, 401);

        $pedido = Pedido::query()->where('user_id', $cliente->id)->find((int) $id);

        if (! $pedido instanceof Pedido) {
            return response()->json(['msg' => 'No se encuentra el pedido'], 404);
        }

        return $this->documentos->pedido($pedido)->stream("pedido-{$pedido->folio}.pdf");
    }

    public function catalogo(Request $request, ContextoCliente $contexto, ?string $cant = null): Response
    {
        $cantidad = is_numeric($cant) ? (int) $cant : null;
        $sucursal = Sucursal::query()->findOrFail($contexto->sucursalId());

        return $this->documentos->catalogo($sucursal, $cantidad)
            ->download("catalogo-productos-sucursal-{$sucursal->id}.pdf");
    }

    public function ofertas(ContextoCliente $contexto): Response
    {
        $sucursal = Sucursal::query()->findOrFail($contexto->sucursalId());

        return $this->documentos->ofertas($sucursal)
            ->download('catalogo-ofertas-'.now()->format('Y-m-d').'.pdf');
    }
}
