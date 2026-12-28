<?php

namespace App\Modules\Lealtad\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\ConsultaCatalogo;
use App\Modules\ApiLegado\PreciosLegado;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Catalogo\Producto;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\EstadoCanje;
use App\Modules\Lealtad\EstadoMovimiento;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\PremioExistencia;
use App\Modules\Lealtad\Servicios\Acumulacion;
use App\Modules\Lealtad\Servicios\ErrorDeLealtad;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Lealtad\TipoBolsa;
use App\Modules\Lealtad\TipoMovimiento;
use App\Modules\Pedidos\Pedido;
use App\Support\Archivos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API de Lealtad para clientes, con las rutas y respuestas de Luin
 * (/api/lealtad/...).
 */
final class LealtadController extends Controller
{
    private const SALDO_VACIO = ['available' => 0, 'pending' => 0, 'expiring' => 0, 'expiring_date' => null, 'used' => 0];

    private const TIPOS = [
        'acumulacion' => 'Acumulación',
        'canje' => 'Canje',
        'reserva' => 'Reserva',
        'liberacion' => 'Liberación de reserva',
        'vencimiento' => 'Vencimiento',
        'ajuste' => 'Ajuste administrativo',
        'reverso_cancelacion' => 'Reverso por cancelación',
        'reverso_devolucion' => 'Reverso por devolución',
    ];

    private const ESTADOS = [
        'pendiente' => 'Pendiente',
        'acreditado' => 'Acreditado',
        'aplicado' => 'Aplicado',
        'cancelado' => 'Cancelado',
    ];

    public function __construct(private readonly Monedero $monedero) {}

    public function bolsas(Request $request): JsonResponse
    {
        $cliente = $this->cliente($request);
        $saldos = $this->monedero->saldos($cliente->id);
        $premiosPorBolsa = Premio::query()
            ->where('activo', true)
            ->where(fn (Builder $q) => $q->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', now()))
            ->whereHas('existencias', fn (Builder $q) => $q->where('sucursal_id', $cliente->sucursal_id)->whereColumn('existencia', '>', 'apartados'))
            ->selectRaw('bolsa_id, COUNT(*) as cuantos')
            ->groupBy('bolsa_id')
            ->pluck('cuantos', 'bolsa_id');

        $datos = Bolsa::query()
            ->where('activa', true)
            ->orWhereIn('id', array_keys($saldos))
            ->get()
            ->sortBy(fn (Bolsa $b) => ($b->tipo === TipoBolsa::General ? '0' : '1').$b->nombre)
            ->map(fn (Bolsa $b) => [
                'id' => $b->id,
                'type' => $b->tipo->value,
                'name' => $b->nombre,
                'laboratorio_id' => $b->laboratorio_id,
                'description' => $b->descripcion,
                'conditions' => array_values(array_filter(array_map('trim', explode("\n", (string) $b->condiciones)))),
                'logo' => Archivos::url($b->logo),
                'active' => $b->activa,
                ...($saldos[$b->id] ?? self::SALDO_VACIO),
                'rewards_available' => (int) ($premiosPorBolsa[$b->id] ?? 0),
            ])
            ->values();

        return response()->json(['data' => $datos, 'informative_total' => $datos->sum('available')]);
    }

    public function premios(Request $request): JsonResponse
    {
        $cliente = $this->cliente($request);
        $saldos = $this->monedero->saldos($cliente->id);

        $premios = Premio::query()
            ->with(['bolsa', 'existencias' => fn ($q) => $q->where('sucursal_id', $cliente->sucursal_id)])
            ->where('activo', true)
            ->whereHas('existencias', fn (Builder $q) => $q->where('sucursal_id', $cliente->sucursal_id))
            ->whereHas('bolsa', fn (Builder $q) => $q->where('activa', true))
            ->where(fn (Builder $q) => $q->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', now()))
            ->when($request->filled('bolsa'), fn (Builder $q) => $q->where('bolsa_id', $request->integer('bolsa')))
            ->orderBy('puntos')
            ->get()
            ->map(function (Premio $premio) use ($saldos) {
                $existencia = $premio->existencias->first();
                $quedan = $existencia instanceof PremioExistencia ? max(0, $existencia->existencia - $existencia->apartados) : 0;
                $disponible = $saldos[$premio->bolsa_id]['available'] ?? 0;
                $motivo = match (true) {
                    $quedan <= 0 => 'Sin existencias en tu sucursal.',
                    $disponible < $premio->puntos => 'Te faltan '.number_format($premio->puntos - $disponible).' pts de '.$premio->bolsa->nombre.'.',
                    default => null,
                };

                return [
                    'id' => $premio->id,
                    'name' => $premio->nombre,
                    'wallet_id' => $premio->bolsa_id,
                    'wallet' => $premio->bolsa->nombre,
                    'category' => $premio->categoria,
                    'description' => $premio->descripcion,
                    'image' => Archivos::url($premio->imagen),
                    'cost' => $premio->puntos,
                    'stock' => $quedan,
                    'per_customer_limit' => $premio->limite_por_cliente,
                    'valid_until' => $premio->vigente_hasta?->toDateString(),
                    'delivery' => $premio->entrega,
                    'can_redeem' => $motivo === null,
                    'reason' => $motivo,
                ];
            })
            ->values();

        return response()->json(['data' => $premios]);
    }

    public function movimientos(Request $request): JsonResponse
    {
        $pagina = Movimiento::query()
            ->with(['bolsa', 'campana'])
            ->where('user_id', $this->cliente($request)->id)
            ->when($request->filled('bolsa'), fn (Builder $q) => $q->where('bolsa_id', $request->integer('bolsa')))
            ->orderByDesc('id')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        $pagina->getCollection()->transform(fn (Movimiento $m) => [
            'id' => $m->id,
            'date' => $m->created_at?->toDateString(),
            'wallet_id' => $m->bolsa_id,
            'wallet' => $m->bolsa->nombre ?? null,
            'type' => self::TIPOS[$m->tipo->value],
            'type_key' => $m->tipo->value,
            'status' => self::ESTADOS[$m->estado->value],
            'status_key' => $m->estado->value,
            'points' => $m->puntos,
            'order' => $m->pedido_id === null ? null : (string) $m->pedido_id,
            'campaign' => $m->campana->nombre ?? null,
            'notes' => $m->notas,
            'expires_at' => $m->vence_el?->toDateString(),
        ]);

        return response()->json($pagina);
    }

    public function canjes(Request $request): JsonResponse
    {
        $canjes = Canje::query()
            ->with(['premio', 'bolsa'])
            ->where('user_id', $this->cliente($request)->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Canje $canje) => $this->canje($canje))
            ->values();

        return response()->json(['data' => $canjes]);
    }

    public function canjear(Request $request): JsonResponse
    {
        $datos = $request->validate(['reward_id' => ['required', 'integer', Rule::exists('lealtad_premios', 'id')]]);

        try {
            $canje = $this->monedero->canjear($this->cliente($request), Premio::query()->findOrFail((int) $datos['reward_id']));
        } catch (ErrorDeLealtad $error) {
            return response()->json(['msg' => $error->getMessage(), 'code' => 'not-eligible'], 422);
        }

        return response()->json([
            'msg' => "Canje {$canje->folio} solicitado. Te avisaremos cuando esté listo.",
            'data' => $this->canje($canje),
        ], 201);
    }

    public function cancelar(Request $request, string $id): JsonResponse
    {
        $cliente = $this->cliente($request);
        $canje = Canje::query()->where('user_id', $cliente->id)->find((int) $id);

        if (! $canje instanceof Canje) {
            return response()->json(['msg' => 'No se encontró el canje.'], 404);
        }

        if ($canje->estado !== EstadoCanje::Solicitado) {
            return response()->json(['msg' => 'Solo puedes cancelar canjes que siguen en Solicitado.'], 422);
        }

        try {
            $canje = $this->monedero->cambiarEstado($canje, EstadoCanje::Cancelado, $cliente, 'Cancelado por el cliente');
        } catch (ErrorDeLealtad $error) {
            return response()->json(['msg' => $error->getMessage()], 422);
        }

        return response()->json(['msg' => "Canje {$canje->folio} cancelado. Tus puntos se liberaron.", 'data' => $this->canje($canje)]);
    }

    /**
     * Puntos que daría el carrito actual (no guarda nada).
     */
    public function simular(Request $request, Acumulacion $acumulacion, PreciosLegado $precios, ConsultaCatalogo $consulta): JsonResponse
    {
        $cliente = $this->cliente($request);
        $lineas = [];

        $items = CarritoItem::query()
            ->where('user_id', $cliente->id)
            ->with(['producto' => fn ($q) => $q->with([...$consulta->relacionesCortas(), 'categorias:id'])])
            ->get();

        foreach ($items as $item) {
            $producto = $item->producto;
            $cotizacion = $producto instanceof Producto ? $precios->cotizar($producto, $item->cantidad) : null;

            if ($producto instanceof Producto && $cotizacion !== null) {
                $lineas[] = [
                    'producto_id' => $producto->id,
                    'laboratorio_id' => $producto->laboratorio_id,
                    'categorias' => array_values(array_map('intval', $producto->categorias->modelKeys())),
                    'importe' => $cotizacion->total,
                ];
            }
        }

        $filas = array_values(array_map(fn (array $a) => [
            'wallet_id' => $a['bolsa']->id,
            'wallet' => $a['bolsa']->nombre,
            'points' => $a['puntos'],
            'base_amount' => $a['base'],
            'rule' => $a['regla']->nombre,
        ], $acumulacion->calcular($lineas, now()->toDateString(), $cliente->sucursal_id)));

        return response()->json(['data' => $filas, 'total' => array_sum(array_column($filas, 'points'))]);
    }

    public function pedido(Request $request, string $id): JsonResponse
    {
        $pedido = Pedido::query()->where('user_id', $this->cliente($request)->id)->find((int) $id);

        if (! $pedido instanceof Pedido) {
            return response()->json(['msg' => 'Pedido no encontrado.'], 404);
        }

        $filas = Movimiento::query()
            ->with(['bolsa', 'campana'])
            ->where('pedido_id', $pedido->id)
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $filas->map(fn (Movimiento $m) => [
                'wallet_id' => $m->bolsa_id,
                'wallet' => $m->bolsa->nombre ?? null,
                'type' => self::TIPOS[$m->tipo->value],
                'status' => self::ESTADOS[$m->estado->value],
                'points' => $m->puntos,
                'campaign' => $m->campana->nombre ?? null,
                'expires_at' => $m->vence_el?->toDateString(),
            ])->values(),
            'processed' => $filas->contains(fn (Movimiento $m) => $m->tipo === TipoMovimiento::Acumulacion && $m->estado !== EstadoMovimiento::Cancelado),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function canje(Canje $canje): array
    {
        $canje->loadMissing(['premio', 'bolsa']);
        $estados = [
            'solicitado' => 'Solicitado', 'aprobado' => 'Aprobado', 'en_preparacion' => 'En preparación',
            'entregado' => 'Entregado', 'cancelado' => 'Cancelado', 'rechazado' => 'Rechazado',
        ];

        return [
            'id' => $canje->id,
            'code' => $canje->folio,
            'date' => $canje->created_at?->toDateString(),
            'reward_id' => $canje->premio_id,
            'reward' => $canje->premio->nombre ?? null,
            'wallet_id' => $canje->bolsa_id,
            'wallet' => $canje->bolsa->nombre ?? null,
            'points' => $canje->puntos,
            'status' => $estados[$canje->estado->value],
            'delivery' => $canje->premio->entrega ?? null,
        ];
    }

    private function cliente(Request $request): User
    {
        $cliente = $request->user();
        abort_unless($cliente instanceof User, 401);

        return $cliente;
    }
}
