<?php

namespace App\Modules\Pagos\PayPal;

use App\Modules\Pagos\ErrorDePasarela;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Lo mínimo de la API REST de PayPal: crear, consultar y capturar una orden
 * y validar la firma de un webhook. En la API legado la orden la crea el
 * front con el SDK; en la v2 la crea el servidor con el total del pedido.
 * En los dos casos se confirma con PayPal antes de dar un pedido por pagado.
 */
final class ClientePayPal
{
    public function configurado(): bool
    {
        return filled(config('services.paypal.client_id')) && filled(config('services.paypal.secret'));
    }

    /**
     * @return array<string, mixed>
     */
    public function orden(string $ordenId): array
    {
        $respuesta = $this->peticion()->get('/v2/checkout/orders/'.rawurlencode($ordenId));

        if ($respuesta->status() === 404) {
            throw new ErrorDePasarela('PayPal no encuentra esa orden.', 'orden-no-existe');
        }

        if (! $respuesta->successful() || ! is_array($respuesta->json())) {
            throw new ErrorDePasarela('No pudimos consultar el pago con PayPal. Intenta de nuevo.', 'paypal-no-responde');
        }

        /** @var array<string, mixed> */
        return $respuesta->json();
    }

    /**
     * Crea una orden por el total del pedido.
     *
     * @return array{id: string, aprobar_url: string}
     */
    public function crearOrden(string $folio, float $total, string $retorno, string $cancelar, string $idempotencia): array
    {
        $respuesta = $this->peticion()
            ->withHeaders(['PayPal-Request-Id' => $idempotencia])
            ->post('/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $folio,
                    'custom_id' => $folio,
                    'description' => 'Pedido '.$folio,
                    'amount' => ['currency_code' => 'MXN', 'value' => number_format($total, 2, '.', '')],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'user_action' => 'PAY_NOW',
                    'shipping_preference' => 'NO_SHIPPING',
                    'return_url' => $retorno,
                    'cancel_url' => $cancelar,
                ]]],
            ]);

        $id = $respuesta->json('id');
        $aprobar = collect((array) $respuesta->json('links', []))
            ->first(fn ($enlace) => in_array(data_get($enlace, 'rel'), ['payer-action', 'approve'], true));

        if (! $respuesta->successful() || ! is_string($id) || ! is_string(data_get($aprobar, 'href'))) {
            throw new ErrorDePasarela('No pudimos iniciar el pago con PayPal. Intenta de nuevo.', 'paypal-no-responde');
        }

        return ['id' => $id, 'aprobar_url' => (string) data_get($aprobar, 'href')];
    }

    /**
     * Captura una orden aprobada por el comprador. Si ya estaba capturada,
     * devuelve la orden como está.
     *
     * @return array<string, mixed>
     */
    public function capturar(string $ordenId): array
    {
        $respuesta = $this->peticion()
            ->withHeaders(['PayPal-Request-Id' => 'captura-'.$ordenId])
            ->withBody('{}', 'application/json')
            ->post('/v2/checkout/orders/'.rawurlencode($ordenId).'/capture');

        if ($respuesta->status() === 422 && str_contains((string) $respuesta->body(), 'ORDER_ALREADY_CAPTURED')) {
            return $this->orden($ordenId);
        }

        if ($respuesta->status() === 422) {
            throw new ErrorDePasarela('PayPal no aprobó el pago.', 'paypal-no-aprobado');
        }

        if (! $respuesta->successful() || ! is_array($respuesta->json())) {
            throw new ErrorDePasarela('No pudimos confirmar el pago con PayPal. Intenta de nuevo.', 'paypal-no-responde');
        }

        /** @var array<string, mixed> */
        return $respuesta->json();
    }

    /**
     * Monto capturado (MXN) de una orden completada, o null si no está pagada.
     *
     * @param  array<string, mixed>  $orden
     */
    public function montoCapturado(array $orden): ?float
    {
        if (($orden['status'] ?? null) !== 'COMPLETED') {
            return null;
        }

        $total = 0.0;

        foreach ((array) ($orden['purchase_units'] ?? []) as $unidad) {
            foreach ((array) data_get($unidad, 'payments.captures', []) as $captura) {
                if (data_get($captura, 'status') === 'COMPLETED' && data_get($captura, 'amount.currency_code') === 'MXN') {
                    $total += (float) data_get($captura, 'amount.value', 0);
                }
            }
        }

        return $total > 0 ? round($total, 2) : null;
    }

    /**
     * @param  array<string, string>  $cabeceras
     * @param  array<string, mixed>  $evento
     */
    public function firmaValida(array $cabeceras, array $evento): bool
    {
        $webhook = config('services.paypal.webhook_id');

        if (! is_string($webhook) || $webhook === '' || ! $this->configurado()) {
            return false;
        }

        try {
            $respuesta = $this->peticion()->post('/v1/notifications/verify-webhook-signature', [
                'auth_algo' => $cabeceras['paypal-auth-algo'] ?? '',
                'cert_url' => $cabeceras['paypal-cert-url'] ?? '',
                'transmission_id' => $cabeceras['paypal-transmission-id'] ?? '',
                'transmission_sig' => $cabeceras['paypal-transmission-sig'] ?? '',
                'transmission_time' => $cabeceras['paypal-transmission-time'] ?? '',
                'webhook_id' => $webhook,
                'webhook_event' => $evento,
            ]);
        } catch (Throwable $error) {
            report($error);

            return false;
        }

        return $respuesta->successful() && $respuesta->json('verification_status') === 'SUCCESS';
    }

    private function peticion(): PendingRequest
    {
        if (! $this->configurado()) {
            throw new ErrorDePasarela('PayPal no está configurado en esta instalación.', 'paypal-sin-configurar');
        }

        return Http::baseUrl($this->base())
            ->timeout(20)
            ->acceptJson()
            ->withToken($this->token());
    }

    /**
     * Pide un token nuevo con las credenciales guardadas, sin usar la caché.
     */
    public function probar(): void
    {
        if (! $this->configurado()) {
            throw new ErrorDePasarela('Primero guarda el Client ID y el Secret de PayPal.', 'paypal-sin-configurar');
        }

        try {
            Cache::forget($this->claveDelToken());
            $this->token();
        } catch (ConnectionException) {
            throw new ErrorDePasarela('No hubo conexión con PayPal. Intenta de nuevo.', 'paypal-no-responde');
        } catch (ErrorDePasarela) {
            throw new ErrorDePasarela('PayPal no aceptó las credenciales. Revisa las llaves y el modo.', 'paypal-credenciales');
        }
    }

    /**
     * Cambia con las credenciales, para no usar el token de una cuenta anterior.
     */
    private function claveDelToken(): string
    {
        return 'pagos.paypal.token.'.hash_hmac('sha256', implode('|', [
            (string) config('services.paypal.modo'), (string) config('services.paypal.client_id'), (string) config('services.paypal.secret'),
        ]), (string) config('app.key'));
    }

    private function token(): string
    {
        /** @var string */
        return Cache::remember($this->claveDelToken(), now()->addMinutes(30), function () {
            $respuesta = Http::baseUrl($this->base())
                ->timeout(20)
                ->asForm()
                ->withBasicAuth((string) config('services.paypal.client_id'), (string) config('services.paypal.secret'))
                ->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']);

            $token = $respuesta->json('access_token');

            if (! $respuesta->successful() || ! is_string($token)) {
                throw new ErrorDePasarela('No pudimos conectar con PayPal. Intenta de nuevo.', 'paypal-no-responde');
            }

            return $token;
        });
    }

    private function base(): string
    {
        return config('services.paypal.modo') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }
}
