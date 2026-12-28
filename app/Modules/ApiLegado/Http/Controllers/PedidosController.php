<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\Recursos\PedidoRecurso;
use App\Modules\Pedidos\EstadoEnvio;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\TipoComprobante;
use App\Modules\Pedidos\TipoEntrega;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Consulta de pedidos del cliente. Crear, editar y cancelar pedidos, y su
 * PDF, llegan con el módulo de pedidos (fase 4).
 */
final class PedidosController extends Controller
{
    /** Campos por los que el front puede filtrar en /purchases. */
    private const FILTROS = ['status_pago', 'status_envio', 'tipo_pago', 'tipo_envio', 'tipo_comprobante', 'cod_compra', 'total', 'created_at'];

    private const OPERADORES = ['=', '!=', '<>', '<', '>', '<=', '>=', 'like'];

    public function index(Request $request): AnonymousResourceCollection
    {
        return PedidoRecurso::collection($this->pedidos($request)->orderByDesc('id')->get());
    }

    public function show(Request $request, string $id): PedidoRecurso|JsonResponse
    {
        $pedido = $this->pedidos($request)->find((int) $id);

        return $pedido instanceof Pedido
            ? PedidoRecurso::make($pedido)
            : response()->json(['msg' => 'No se encuentra el pedido'], 404);
    }

    public function buscar(Request $request): AnonymousResourceCollection
    {
        $datos = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'itemsPerPage' => ['nullable', 'integer', 'min:1', 'max:100'],
            'orderBy' => ['nullable', Rule::in(['asc', 'desc'])],
            'filters' => ['nullable', 'array', 'max:10'],
            'filters.*.property' => ['required', Rule::in(self::FILTROS)],
            'filters.*.operator' => ['required', Rule::in(self::OPERADORES)],
            'filters.*.value' => ['nullable', fn (string $campo, mixed $valor, \Closure $falla) => is_scalar($valor) || $falla('El valor del filtro no es válido.')],
        ]);

        $query = $this->pedidos($request);

        foreach ($datos['filters'] ?? [] as $filtro) {
            $this->filtrar($query, $filtro['property'], $filtro['operator'], $filtro['value'] ?? null);
        }

        return PedidoRecurso::collection(
            $query->orderBy('created_at', $datos['orderBy'] ?? 'desc')
                ->paginate((int) ($datos['itemsPerPage'] ?? 15), ['*'], 'page', (int) ($datos['page'] ?? 1)),
        );
    }

    /**
     * @param  Builder<Pedido>  $query
     */
    private function filtrar(Builder $query, string $campo, string $operador, mixed $valor): void
    {
        $operador = $operador === '<>' ? '!=' : $operador;
        $valor = is_scalar($valor) ? (string) $valor : null;

        match ($campo) {
            'status_pago' => $query->whereHas('estadoPago', fn (Builder $q) => $this->porEstado($q, $operador, $valor)),
            'status_envio' => $query->whereHas('estadoEnvio', fn (Builder $q) => $this->porEstado($q, $operador, $valor)),
            'tipo_pago' => $query->where('forma_pago', $operador, $valor),
            'tipo_envio' => $query->where('tipo_entrega', $operador, $this->tipoEntrega($valor)),
            'tipo_comprobante' => $query->where('tipo_comprobante', $operador, $this->tipoComprobante($valor)),
            'cod_compra' => $query->where('folio', $operador, $valor),
            'total' => $query->where('total', $operador, (float) $valor),
            default => $query->where('created_at', $operador, $valor),
        };
    }

    /**
     * Los fronts filtran por el texto del estado; se compara con el nombre
     * del catálogo o con su clave.
     *
     * @param  Builder<EstadoPago>|Builder<EstadoEnvio>  $query
     */
    private function porEstado(Builder $query, string $operador, ?string $valor): void
    {
        if ($operador === '=' || $operador === 'like') {
            $query->where(fn (Builder $q) => $q->where('nombre', $operador, $valor)->orWhere('clave', $operador, $valor));

            return;
        }

        $query->where('nombre', $operador, $valor);
    }

    private function tipoEntrega(?string $valor): string
    {
        return $valor !== null && str_starts_with(strtolower($valor), 'recog') ? TipoEntrega::Recogida->value : TipoEntrega::Envio->value;
    }

    private function tipoComprobante(?string $valor): string
    {
        return $valor !== null && str_starts_with(strtolower($valor), 'fact') ? TipoComprobante::Factura->value : TipoComprobante::Ticket->value;
    }

    /**
     * @return Builder<Pedido>
     */
    private function pedidos(Request $request): Builder
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return Pedido::query()
            ->where('user_id', $usuario->id)
            ->with(['lineas.producto', 'sucursal', 'estadoPago', 'estadoEnvio']);
    }
}
