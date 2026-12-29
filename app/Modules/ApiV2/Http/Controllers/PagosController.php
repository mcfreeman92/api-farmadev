<?php

namespace App\Modules\ApiV2\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiV2\Importe;
use App\Modules\ApiV2\Problema;
use App\Modules\Pagos\ErrorDePasarela;
use App\Modules\Pagos\EstadoTransaccion;
use App\Modules\Pagos\OpenPay\ClienteOpenPay;
use App\Modules\Pagos\Pago;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\PasarelasActivas;
use App\Modules\Pagos\PayPal\ClientePayPal;
use App\Modules\Pagos\RegistrarPago;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * Pago de un pedido ya creado. El monto siempre es el total guardado en el
 * pedido; el front no lo manda. El pedido solo pasa a pagado cuando la
 * pasarela lo confirma (aquí, al volver del banco o de PayPal, o por su
 * webhook firmado).
 */
final class PagosController extends Controller
{
    public function __construct(private readonly RegistrarPago $registrar) {}

    public function iniciar(Request $request, string $folio, ClienteOpenPay $openpay, ClientePayPal $paypal): JsonResponse
    {
        $clave = $request->header('Idempotency-Key');

        if (! is_string($clave) || $clave === '' || strlen($clave) > 80) {
            return Problema::respuesta(400, 'idempotencia-requerida', 'Manda la cabecera Idempotency-Key (máximo 80 caracteres).');
        }

        $pedido = $this->pedido($request, $folio);
        $datos = $request->validate([
            'pasarela' => ['required', Rule::in(array_map(fn (Pasarela $p) => $p->value, PasarelasActivas::todas()))],
            'token_tarjeta' => [Rule::requiredIf($request->input('pasarela') === Pasarela::OpenPay->value), 'nullable', 'string', 'max:100'],
            'device_session_id' => [Rule::requiredIf($request->input('pasarela') === Pasarela::OpenPay->value), 'nullable', 'string', 'max:255'],
        ], ['pasarela.in' => 'Esa forma de pago no está disponible.']);

        $memoria = "v2-pago:{$pedido->id}:".hash('sha256', $clave);

        return Cache::lock("v2-pago-pedido:{$pedido->id}", 30)->block(15, function () use ($pedido, $datos, $memoria, $clave, $openpay, $paypal) {
            $previo = Cache::get($memoria);

            if (is_int($previo) && ($pago = Pago::query()->find($previo)) instanceof Pago) {
                return response()->json($this->intento($pago), 201);
            }

            $pedido->refresh()->load('estadoPago');

            if (($pedido->estadoPago->clave ?? null) === EstadoPago::PAGADO) {
                return Problema::respuesta(409, 'ya-pagado', 'Este pedido ya está pagado.');
            }

            if (in_array($pedido->estadoPago->clave ?? null, ['cancelado', 'reembolsado'], true)) {
                return Problema::respuesta(409, 'pedido-cerrado', 'Este pedido ya no se puede pagar.');
            }

            $pasarela = Pasarela::from($datos['pasarela']);

            try {
                $pago = match ($pasarela) {
                    Pasarela::OpenPay => $this->openpay($pedido, $datos, $openpay),
                    Pasarela::PayPal => $this->paypal($pedido, $clave, $paypal),
                    Pasarela::Transferencia => $this->transferencia($pedido),
                };
            } catch (ErrorDePasarela $error) {
                return Problema::respuesta(502, $error->codigo ?? 'pasarela-no-responde', $error->getMessage());
            }

            Cache::put($memoria, $pago->id, now()->addDay());

            return response()->json($this->intento($pago), 201);
        });
    }

    /**
     * Vuelta del cliente desde 3D Secure o PayPal: se pregunta a la
     * pasarela cómo quedó el pago.
     */
    public function confirmar(Request $request, string $folio, string $id, ClienteOpenPay $openpay, ClientePayPal $paypal): JsonResponse
    {
        $pedido = $this->pedido($request, $folio);
        $pago = Pago::query()->where('pedido_id', $pedido->id)->find((int) $id);

        if (! $pago instanceof Pago || $pago->referencia_externa === null || $pago->pasarela === Pasarela::Transferencia) {
            return Problema::respuesta(404, 'no-encontrado', 'No encontramos ese pago.');
        }

        if ($pago->estado !== EstadoTransaccion::Pendiente) {
            return response()->json($this->intento($pago));
        }

        try {
            if ($pago->pasarela === Pasarela::OpenPay) {
                $cargo = $openpay->cargo($pago->referencia_externa);
                $estado = match ((string) ($cargo['status'] ?? '')) {
                    'completed' => EstadoTransaccion::Aprobado,
                    'failed', 'cancelled' => EstadoTransaccion::Rechazado,
                    default => EstadoTransaccion::Pendiente,
                };
                $monto = $estado === EstadoTransaccion::Aprobado ? (float) ($cargo['amount'] ?? 0) : (float) $pago->monto;
            } else {
                $orden = $paypal->capturar($pago->referencia_externa);
                $capturado = $paypal->montoCapturado($orden);
                $estado = $capturado !== null ? EstadoTransaccion::Aprobado : EstadoTransaccion::Pendiente;
                $monto = $capturado ?? (float) $pago->monto;
            }
        } catch (ErrorDePasarela $error) {
            return $error->codigo === 'paypal-no-aprobado'
                ? Problema::respuesta(409, 'pago-sin-aprobar', 'El pago todavía no está aprobado en PayPal.')
                : Problema::respuesta(502, 'pasarela-no-responde', $error->getMessage());
        }

        $pago = ($this->registrar)($pedido, $pago->pasarela, $pago->referencia_externa, $estado, $monto, ['confirmado_por' => 'cliente']);

        return response()->json($this->intento($pago));
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function openpay(Pedido $pedido, array $datos, ClienteOpenPay $openpay): Pago
    {
        $cliente = $pedido->user;
        $intento = Pago::query()->where('pedido_id', $pedido->id)->where('pasarela', Pasarela::OpenPay)->count() + 1;

        try {
            $cargo = $openpay->cobrar(
                (string) $datos['token_tarjeta'],
                (string) $datos['device_session_id'],
                (float) $pedido->total,
                $pedido->folio.($intento > 1 ? '-'.$intento : ''),
                'Pedido '.$pedido->folio,
                ['nombre' => $cliente->name, 'apellidos' => (string) ($cliente->cliente->apellidos ?? ''), 'correo' => $cliente->email],
                $this->retorno($pedido),
            );
        } catch (ErrorDePasarela $error) {
            if (in_array($error->codigo, ['openpay-sin-configurar', 'openpay-no-responde'], true)) {
                throw $error;
            }

            return ($this->registrar)($pedido, Pasarela::OpenPay, null, EstadoTransaccion::Rechazado, (float) $pedido->total, ['error' => $error->codigo, 'mensaje' => $error->getMessage()]);
        }

        $id = (string) ($cargo['id'] ?? '');
        $estado = (string) ($cargo['status'] ?? '');
        $url = data_get($cargo, 'payment_method.url');

        if ($estado === 'charge_pending' && is_string($url)) {
            $pedido->forceFill(['referencia_pago_url' => $url])->save();

            return ($this->registrar)($pedido, Pasarela::OpenPay, $id, EstadoTransaccion::Pendiente, (float) $pedido->total, ['status' => $estado, 'url' => $url]);
        }

        return ($this->registrar)(
            $pedido,
            Pasarela::OpenPay,
            $id !== '' ? $id : null,
            $estado === 'completed' ? EstadoTransaccion::Aprobado : EstadoTransaccion::Rechazado,
            $estado === 'completed' ? (float) ($cargo['amount'] ?? 0) : (float) $pedido->total,
            ['status' => $estado],
        );
    }

    private function paypal(Pedido $pedido, string $clave, ClientePayPal $paypal): Pago
    {
        $orden = $paypal->crearOrden(
            $pedido->folio,
            (float) $pedido->total,
            $this->retorno($pedido),
            (string) (config('farmadev.api_v2.url_pago_cancelado') ?: $this->retorno($pedido)),
            'v2-'.$pedido->id.'-'.hash('sha256', $clave),
        );

        return ($this->registrar)($pedido, Pasarela::PayPal, $orden['id'], EstadoTransaccion::Pendiente, (float) $pedido->total, ['url' => $orden['aprobar_url']]);
    }

    private function transferencia(Pedido $pedido): Pago
    {
        $pedido->forceFill(['forma_pago' => Pasarela::Transferencia->value])->save();

        return ($this->registrar)($pedido, Pasarela::Transferencia, null, EstadoTransaccion::Pendiente, (float) $pedido->total);
    }

    /**
     * @return array<string, mixed>
     */
    private function intento(Pago $pago): array
    {
        $url = $pago->estado === EstadoTransaccion::Pendiente ? data_get($pago->respuesta, 'url') : null;
        $transferencia = config('farmadev.transferencia');

        return [
            'id' => $pago->id,
            'pasarela' => $pago->pasarela->value,
            'estado' => match (true) {
                $pago->estado === EstadoTransaccion::Pendiente && is_string($url) => 'requiere_accion',
                default => $pago->estado->value,
            },
            'monto' => Importe::de($pago->monto),
            'url_redireccion' => is_string($url) ? $url : null,
            'referencia_transferencia' => $pago->pasarela === Pasarela::Transferencia && is_array($transferencia) ? [
                ...$transferencia,
                'referencia' => $pago->pedido->folio ?? null,
            ] : null,
            'mensaje' => data_get($pago->respuesta, 'mensaje'),
        ];
    }

    private function retorno(Pedido $pedido): string
    {
        $base = config('farmadev.api_v2.url_pago_terminado') ?: config('services.openpay.url_retorno') ?: url('/');

        return $base.(str_contains((string) $base, '?') ? '&' : '?').'pedido='.rawurlencode($pedido->folio);
    }

    private function pedido(Request $request, string $folio): Pedido
    {
        $cliente = $request->user();
        abort_unless($cliente instanceof User, 401);

        return Pedido::query()->where('user_id', $cliente->id)->where('folio', $folio)->firstOrFail();
    }
}
