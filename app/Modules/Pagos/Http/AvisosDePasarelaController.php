<?php

namespace App\Modules\Pagos\Http;

use App\Http\Controllers\Controller;
use App\Modules\Pagos\ErrorDePasarela;
use App\Modules\Pagos\EstadoTransaccion;
use App\Modules\Pagos\OpenPay\ClienteOpenPay;
use App\Modules\Pagos\Pago;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\PayPal\ClientePayPal;
use App\Modules\Pagos\RegistrarPago;
use App\Modules\Pagos\WebhookEvento;
use App\Modules\Pedidos\Pedido;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Avisos (webhooks) de las pasarelas. Cada aviso se autentica, se guarda una
 * sola vez y, antes de tocar un pedido, se vuelve a consultar el cobro con
 * la pasarela: nunca se confía en lo que dice el cuerpo del aviso.
 */
final class AvisosDePasarelaController extends Controller
{
    public function __construct(private readonly RegistrarPago $registrar) {}

    public function openpay(Request $request, ClienteOpenPay $openpay): JsonResponse
    {
        $usuario = config('services.openpay.webhook_usuario');
        $contrasena = config('services.openpay.webhook_contrasena');

        if (! is_string($usuario) || $usuario === '' || ! is_string($contrasena) || $contrasena === ''
            || ! hash_equals($usuario, (string) $request->getUser()) || ! hash_equals($contrasena, (string) $request->getPassword())) {
            return response()->json(['ok' => false], 401);
        }

        $tipo = (string) $request->input('type', '');
        $cargo = $request->input('transaction.id');

        // OpenPay manda un aviso de verificación al dar de alta el webhook.
        if ($tipo === 'verification' || ! is_string($cargo) || ! in_array($tipo, ['charge.succeeded', 'charge.failed', 'charge.cancelled', 'charge.refunded'], true)) {
            return response()->json(['ok' => true]);
        }

        if (! $this->primeraVez(Pasarela::OpenPay, $cargo.':'.$tipo, $tipo, $request->all())) {
            return response()->json(['ok' => true]);
        }

        $pago = Pago::query()->where('pasarela', Pasarela::OpenPay)->where('referencia_externa', $cargo)->with('pedido')->first();

        if (! $pago instanceof Pago || ! $pago->pedido instanceof Pedido) {
            return response()->json(['ok' => true]);
        }

        try {
            $consultado = $openpay->cargo($cargo);
        } catch (ErrorDePasarela $error) {
            Log::warning('No se pudo confirmar un aviso de OpenPay', ['cargo' => $cargo, 'error' => $error->codigo]);
            $this->olvidar(Pasarela::OpenPay, $cargo.':'.$tipo);

            return response()->json(['ok' => false], 503);
        }

        $estado = match ($consultado['status'] ?? null) {
            'completed' => EstadoTransaccion::Aprobado,
            'failed', 'cancelled' => EstadoTransaccion::Rechazado,
            'refunded' => EstadoTransaccion::Reembolsado,
            default => null,
        };

        if ($estado !== null) {
            ($this->registrar)($pago->pedido, Pasarela::OpenPay, $cargo, $estado, (float) ($consultado['amount'] ?? $pago->monto), ['status' => $consultado['status']]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Antes /api/callback-paypal no hacía nada. Ahora recibe los avisos de
     * PayPal con su firma validada.
     */
    public function paypal(Request $request, ClientePayPal $paypal): JsonResponse
    {
        $evento = $request->all();
        $cabeceras = array_map(fn ($valores) => (string) ($valores[0] ?? ''), array_change_key_case($request->headers->all()));

        if (! $paypal->firmaValida($cabeceras, $evento)) {
            return response()->json(['ok' => false], 400);
        }

        $tipo = (string) ($evento['event_type'] ?? '');

        // Órdenes creadas por la API v2: al aprobarlas el comprador, se capturan aquí.
        if ($tipo === 'CHECKOUT.ORDER.APPROVED') {
            $aprobada = data_get($evento, 'resource.id');

            if (is_string($aprobada) && Pago::query()->where('pasarela', Pasarela::PayPal)->where('referencia_externa', $aprobada)->exists()) {
                try {
                    $paypal->capturar($aprobada);
                } catch (ErrorDePasarela) {
                    return response()->json(['ok' => false], 503);
                }
            }

            return response()->json(['ok' => true]);
        }

        $orden = data_get($evento, 'resource.supplementary_data.related_ids.order_id');

        if (! is_string($orden) || ! in_array($tipo, ['PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.REFUNDED'], true)) {
            return response()->json(['ok' => true]);
        }

        if (! $this->primeraVez(Pasarela::PayPal, (string) ($evento['id'] ?? $orden.':'.$tipo), $tipo, $evento)) {
            return response()->json(['ok' => true]);
        }

        $pedido = Pago::query()->where('pasarela', Pasarela::PayPal)->where('referencia_externa', $orden)->first()->pedido
            ?? Pedido::query()->where('folio', $orden)->first();

        if (! $pedido instanceof Pedido) {
            return response()->json(['ok' => true]);
        }

        try {
            $datos = $paypal->orden($orden);
        } catch (ErrorDePasarela) {
            $this->olvidar(Pasarela::PayPal, (string) ($evento['id'] ?? $orden.':'.$tipo));

            return response()->json(['ok' => false], 503);
        }

        $monto = $paypal->montoCapturado($datos);
        $estado = match (true) {
            $tipo === 'PAYMENT.CAPTURE.REFUNDED' => EstadoTransaccion::Reembolsado,
            $monto !== null => EstadoTransaccion::Aprobado,
            $tipo === 'PAYMENT.CAPTURE.DENIED' => EstadoTransaccion::Rechazado,
            default => EstadoTransaccion::Pendiente,
        };

        ($this->registrar)($pedido, Pasarela::PayPal, $orden, $estado, $monto ?? (float) $pedido->total, ['status' => $datos['status'] ?? null]);

        return response()->json(['ok' => true]);
    }

    /**
     * Detalle de una orden de PayPal (ruta paypal-process de antes).
     */
    public function ordenPayPal(string $orderId, ClientePayPal $paypal): JsonResponse
    {
        try {
            return response()->json($paypal->orden($orderId));
        } catch (ErrorDePasarela $error) {
            return response()->json(['msg' => $error->getMessage()], $error->codigo === 'orden-no-existe' ? 404 : 503);
        }
    }

    /**
     * @param  array<string, mixed>  $carga
     */
    private function primeraVez(Pasarela $pasarela, string $evento, string $tipo, array $carga): bool
    {
        try {
            WebhookEvento::query()->create([
                'pasarela' => $pasarela,
                'evento_id' => mb_substr($evento, 0, 120),
                'tipo' => mb_substr($tipo, 0, 80),
                'carga' => $carga,
                'procesado_en' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * Si no se pudo procesar, la pasarela reintenta y el aviso debe contar
     * como nuevo.
     */
    private function olvidar(Pasarela $pasarela, string $evento): void
    {
        WebhookEvento::query()->where('pasarela', $pasarela)->where('evento_id', mb_substr($evento, 0, 120))->delete();
    }
}
