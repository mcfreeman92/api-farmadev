<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\Http\Middleware\OperarComoCliente;
use App\Modules\Pagos\ErrorDePasarela;
use App\Modules\Pagos\EstadoTransaccion;
use App\Modules\Pagos\OpenPay\ClienteOpenPay;
use App\Modules\Pagos\Pago;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\PasarelasActivas;
use App\Modules\Pagos\PayPal\ClientePayPal;
use App\Modules\Pagos\RegistrarPago;
use App\Modules\Pedidos\Crear\CrearPedido;
use App\Modules\Pedidos\Crear\ErrorDePedido;
use App\Modules\Pedidos\Crear\RevisarPedido;
use App\Modules\Pedidos\Crear\SolicitudPedido;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\TipoComprobante;
use App\Modules\Pedidos\TipoEntrega;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Compra en la API legado: /compra (La Farmacia Central, FarmadistOTC y
 * Dimefa) y los pagos de Luin con OpenPay y transferencia.
 *
 * A diferencia de antes, el estado de pago nunca lo decide el front: el
 * pedido nace pendiente y solo lo marca pagado la pasarela, después de
 * confirmar con ella el monto. Los importes salen del motor de precios.
 */
final class CompraController extends Controller
{
    public function __construct(
        private readonly CrearPedido $crear,
        private readonly RevisarPedido $revisar,
        private readonly RegistrarPago $registrar,
    ) {}

    public function store(Request $request, ClientePayPal $paypal): JsonResponse
    {
        $datos = $this->validar($request, [
            'tipo_pago' => ['nullable', 'string', 'max:60'],
            'cod_compra' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $pedido = ($this->crear)($this->solicitud($request, $datos, PasarelasActivas::desdeTexto($datos['tipo_pago'] ?? null)->value ?? ($datos['tipo_pago'] ?? null)));
        } catch (ErrorDePedido $error) {
            return $this->errorDePedido($error);
        }

        if (PasarelasActivas::desdeTexto($datos['tipo_pago'] ?? null) === Pasarela::PayPal && filled($datos['cod_compra'] ?? null)) {
            $this->confirmarPayPal($paypal, $pedido, (string) $datos['cod_compra']);
        }

        return response()->json(['msg' => 'Compra Almacenada', 'id_compra' => $pedido->id]);
    }

    /**
     * El backend anterior no hacía nada en estas rutas.
     */
    public function sinCambios(): JsonResponse
    {
        return response()->json(['msg' => 'Los pedidos no se editan ni se cancelan desde aquí. Contacta a tu sucursal.'], 403);
    }

    public function configuracionOpenPay(ClienteOpenPay $openpay): JsonResponse
    {
        if (! $openpay->configurado() || ! PasarelasActivas::incluye(Pasarela::OpenPay)) {
            return response()->json(['error' => 'Configuración de pago no disponible'], 500);
        }

        return response()->json($openpay->configuracionPublica())
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('Pragma', 'no-cache');
    }

    public function pagarConTarjeta(Request $request, ClienteOpenPay $openpay): JsonResponse
    {
        $datos = $this->validar($request, [
            'token_id' => ['required', 'string', 'max:100'],
            'device_session_id' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paymentMethod' => ['required', 'string', 'max:60'],
            'redirect_url' => ['nullable', 'url:https', 'max:500'],
        ]);

        if (! $openpay->configurado() || ! PasarelasActivas::incluye(Pasarela::OpenPay)) {
            return response()->json(['success' => false, 'msg' => 'El pago con tarjeta no está disponible.', 'error_code' => 'NO_DISPONIBLE'], 422);
        }

        $solicitud = $this->solicitud($request, $datos, Pasarela::OpenPay->value);

        try {
            if ($cambio = $this->totalCambio($solicitud, (float) $datos['amount'])) {
                return $cambio;
            }

            $pedido = ($this->crear)($solicitud);
        } catch (ErrorDePedido $error) {
            return $this->errorDePedido($error, ['success' => false]);
        }

        $cliente = $solicitud->cliente;
        $retorno = config('services.openpay.url_retorno') ?: ($datos['redirect_url'] ?? url('/'));

        try {
            $cargo = $openpay->cobrar(
                (string) $datos['token_id'],
                (string) $datos['device_session_id'],
                (float) $pedido->total,
                $pedido->folio,
                'Pedido '.$pedido->folio,
                ['nombre' => $cliente->name, 'apellidos' => (string) ($cliente->cliente->apellidos ?? ''), 'correo' => $cliente->email],
                (string) $retorno,
            );
        } catch (ErrorDePasarela $error) {
            // Sin respuesta del banco no se sabe si cobró: el pedido queda pendiente.
            if ($error->codigo !== 'openpay-no-responde') {
                ($this->registrar)($pedido, Pasarela::OpenPay, null, EstadoTransaccion::Rechazado, (float) $pedido->total, ['error' => $error->codigo]);
            }

            return response()->json(['success' => false, 'msg' => $error->getMessage(), 'error_code' => $error->codigo ?? 'PAYMENT_ERROR'], 400);
        }

        $id = (string) ($cargo['id'] ?? '');
        $estado = (string) ($cargo['status'] ?? '');
        $url = data_get($cargo, 'payment_method.url');

        if ($estado === 'charge_pending' && is_string($url)) {
            ($this->registrar)($pedido, Pasarela::OpenPay, $id, EstadoTransaccion::Pendiente, (float) $pedido->total, ['status' => $estado]);
            $pedido->forceFill(['referencia_pago_url' => $url])->save();

            return response()->json([
                'success' => true,
                'needs_3ds' => true,
                'redirect_url' => $url,
                'transaction_id' => $id,
                'id_compra' => $pedido->id,
            ]);
        }

        if ($estado !== 'completed') {
            ($this->registrar)($pedido, Pasarela::OpenPay, $id ?: null, EstadoTransaccion::Rechazado, (float) $pedido->total, ['status' => $estado]);

            return response()->json(['success' => false, 'msg' => 'No se pudo cobrar con la tarjeta.', 'error_code' => 'PAYMENT_ERROR'], 400);
        }

        ($this->registrar)($pedido, Pasarela::OpenPay, $id, EstadoTransaccion::Aprobado, (float) ($cargo['amount'] ?? 0), ['status' => $estado]);

        return response()->json([
            'success' => true,
            'msg' => 'Compra realizada exitosamente',
            'id_compra' => $pedido->id,
            'transaction_id' => $id,
        ]);
    }

    public function pagarConTransferencia(Request $request): JsonResponse
    {
        $datos = $this->validar($request, [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paymentMethod' => ['required', 'string', 'max:60'],
        ]);

        if (! PasarelasActivas::incluye(Pasarela::Transferencia)) {
            return response()->json(['success' => false, 'msg' => 'El pago por transferencia no está disponible.'], 422);
        }

        $solicitud = $this->solicitud($request, $datos, Pasarela::Transferencia->value);

        try {
            if ($cambio = $this->totalCambio($solicitud, (float) $datos['amount'])) {
                return $cambio;
            }

            $pedido = ($this->crear)($solicitud);
        } catch (ErrorDePedido $error) {
            return $this->errorDePedido($error, ['success' => false]);
        }

        return response()->json(['msg' => 'Compra Almacenada', 'id_compra' => $pedido->id]);
    }

    public function verificar3ds(Request $request, string $transactionId, ClienteOpenPay $openpay): JsonResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        $pago = Pago::query()
            ->where('pasarela', Pasarela::OpenPay)
            ->where('referencia_externa', $transactionId)
            ->whereHas('pedido', fn ($q) => $q->where('user_id', $usuario->id))
            ->with('pedido')
            ->first();

        if (! $pago instanceof Pago || ! $pago->pedido instanceof Pedido) {
            return response()->json(['success' => false, 'msg' => 'Orden no encontrada para esta transacción.'], 404);
        }

        try {
            $cargo = $openpay->cargo($transactionId);
        } catch (ErrorDePasarela) {
            return response()->json(['success' => false, 'msg' => 'No se pudo verificar el pago. Intenta más tarde.'], 400);
        }

        $estado = (string) ($cargo['status'] ?? '');

        if ($estado === 'completed') {
            ($this->registrar)($pago->pedido, Pasarela::OpenPay, $transactionId, EstadoTransaccion::Aprobado, (float) ($cargo['amount'] ?? 0), ['status' => $estado]);

            return response()->json(['success' => true, 'msg' => 'Pago confirmado exitosamente', 'id_compra' => $pago->pedido_id, 'status' => $estado]);
        }

        if (in_array($estado, ['failed', 'cancelled'], true)) {
            ($this->registrar)($pago->pedido, Pasarela::OpenPay, $transactionId, EstadoTransaccion::Rechazado, (float) $pago->monto, ['status' => $estado]);
        }

        return response()->json(['success' => false, 'msg' => 'El pago aún no ha sido confirmado. Estado: '.$estado, 'status' => $estado]);
    }

    /**
     * Confirma con PayPal la orden que el front ya cobró. Si PayPal no la da
     * por pagada con el monto completo, el pedido queda pendiente.
     */
    private function confirmarPayPal(ClientePayPal $paypal, Pedido $pedido, string $orden): void
    {
        try {
            $datos = $paypal->orden($orden);
            $monto = $paypal->montoCapturado($datos);

            ($this->registrar)(
                $pedido,
                Pasarela::PayPal,
                $orden,
                $monto === null ? EstadoTransaccion::Pendiente : EstadoTransaccion::Aprobado,
                $monto ?? (float) $pedido->total,
                ['status' => $datos['status'] ?? null, 'id' => $datos['id'] ?? null],
            );
        } catch (Throwable $error) {
            Log::warning('No se confirmó el pago de PayPal del pedido', ['pedido' => $pedido->id, 'error' => $error->getMessage()]);
        }
    }

    /**
     * Antes se cobraba el monto que mandaba el front. Ahora se cobra el total
     * del motor de precios y, si no coincide con lo que vio el cliente, se
     * le avisa antes de cobrar.
     */
    private function totalCambio(SolicitudPedido $solicitud, float $esperado): ?JsonResponse
    {
        $total = round(array_sum(array_map(fn ($r) => $r->cotizacion->total, ($this->revisar)($solicitud))), 2);

        if (abs($total - round($esperado, 2)) < 0.01) {
            return null;
        }

        return response()->json([
            'success' => false,
            'msg' => 'El total de tu compra cambió a $'.number_format($total, 2).'. Revisa tu carrito.',
            'code' => 'total-cambio',
            'total' => $total,
        ], 409);
    }

    /**
     * @param  array<string, list<mixed>>  $extra
     * @return array<string, mixed>
     */
    private function validar(Request $request, array $extra): array
    {
        return $request->validate([
            'products' => ['required', 'array', 'min:1', 'max:200'],
            'products.*.id' => ['required', 'integer'],
            'products.*.cant' => ['required', 'integer', 'min:1', 'max:100000'],
            'tipo_envio' => ['nullable', 'string', 'max:30'],
            'tipo_comprobante' => ['nullable', 'string', 'max:30'],
            'shipping_address' => ['nullable', 'integer'],
            'billing_address' => ['nullable', 'integer'],
            'notas' => ['nullable', 'string', 'max:500'],
            ...$extra,
        ], [
            'products.required' => 'Faltan datos para completar la compra',
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function solicitud(Request $request, array $datos, ?string $formaPago): SolicitudPedido
    {
        $cliente = $request->user();
        abort_unless($cliente instanceof User, 401);

        $cantidades = [];

        foreach ($datos['products'] as $producto) {
            $id = (int) $producto['id'];
            $cantidades[$id] = ($cantidades[$id] ?? 0) + (int) $producto['cant'];
        }

        $entrega = mb_strtolower((string) ($datos['tipo_envio'] ?? 'Recogida'));
        $comprobante = mb_strtolower((string) ($datos['tipo_comprobante'] ?? 'Factura'));

        return new SolicitudPedido(
            cliente: $cliente,
            cantidades: $cantidades,
            tipoEntrega: str_starts_with($entrega, 'recog') || str_starts_with($entrega, 'acude') || $entrega === '' ? TipoEntrega::Recogida : TipoEntrega::Envio,
            tipoComprobante: str_starts_with($comprobante, 'ticket') ? TipoComprobante::Ticket : TipoComprobante::Factura,
            formaPago: $formaPago,
            direccionEnvioId: isset($datos['shipping_address']) ? (int) $datos['shipping_address'] : null,
            datosFacturacionId: isset($datos['billing_address']) ? (int) $datos['billing_address'] : null,
            notas: $datos['notas'] ?? null,
            capturadoPor: OperarComoCliente::usuarioReal($request),
            canal: 'legado',
            folio: $datos['cod_compra'] ?? null,
            datosLegado: array_filter([
                'tipo_envio' => $datos['tipo_envio'] ?? null,
                'tipo_pago' => $datos['tipo_pago'] ?? $datos['paymentMethod'] ?? null,
                'tipo_comprobante' => $datos['tipo_comprobante'] ?? null,
            ], fn ($valor) => $valor !== null),
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function errorDePedido(ErrorDePedido $error, array $extra = []): JsonResponse
    {
        return response()->json([...$extra, 'msg' => $error->getMessage(), 'code' => $error->codigo, ...$error->detalles], 422);
    }
}
