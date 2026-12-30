<?php

namespace App\Modules\Pagos\OpenPay;

use App\Modules\Pagos\ErrorDePasarela;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cargos con tarjeta por la API REST de OpenPay. La tarjeta nunca pasa por
 * este servidor: el front la convierte en un token con la llave pública.
 */
final class ClienteOpenPay
{
    public function configurado(): bool
    {
        return filled(config('services.openpay.merchant_id')) && filled(config('services.openpay.llave_privada'));
    }

    /**
     * Lo que el front necesita para tokenizar la tarjeta. Solo datos públicos.
     *
     * @return array<string, mixed>
     */
    public function configuracionPublica(): array
    {
        return [
            'merchant_id' => config('services.openpay.merchant_id'),
            'public_key' => config('services.openpay.llave_publica'),
            'sandbox_mode' => $this->enPruebas(),
            'country' => 'MX',
            'currency' => 'MXN',
        ];
    }

    /**
     * Cargo con 3D Secure. Devuelve el cargo de OpenPay; si su estado es
     * charge_pending, payment_method.url lleva al banco.
     *
     * @param  array{nombre: string, apellidos: string, correo: string}  $cliente
     * @return array<string, mixed>
     */
    public function cobrar(string $token, string $sesion, float $monto, string $pedido, string $descripcion, array $cliente, string $retorno): array
    {
        $respuesta = $this->enviar(fn () => $this->peticion()->post($this->ruta('charges'), [
            'method' => 'card',
            'source_id' => $token,
            'device_session_id' => $sesion,
            'amount' => round($monto, 2),
            'currency' => 'MXN',
            'description' => $descripcion,
            'order_id' => $pedido,
            'use_3d_secure' => true,
            'redirect_url' => $retorno,
            'customer' => [
                'name' => $cliente['nombre'],
                'last_name' => $cliente['apellidos'],
                'email' => $cliente['correo'],
            ],
        ]));

        return $this->leer($respuesta);
    }

    /**
     * @return array<string, mixed>
     */
    public function cargo(string $id): array
    {
        return $this->leer($this->enviar(fn () => $this->peticion()->get($this->ruta('charges/'.rawurlencode($id)))));
    }

    /**
     * Sin respuesta de OpenPay no se sabe si cobró: se avisa con un código
     * propio para no dar el pago por rechazado.
     *
     * @param  callable(): Response  $peticion
     */
    private function enviar(callable $peticion): Response
    {
        try {
            $respuesta = $peticion();
        } catch (ConnectionException) {
            throw new ErrorDePasarela('No pudimos comunicarnos con el banco. Revisa tus pedidos antes de intentar de nuevo.', 'openpay-no-responde');
        }

        if ($respuesta->serverError()) {
            Log::warning('OpenPay no respondió bien', ['estado' => $respuesta->status()]);

            throw new ErrorDePasarela('No pudimos comunicarnos con el banco. Revisa tus pedidos antes de intentar de nuevo.', 'openpay-no-responde');
        }

        return $respuesta;
    }

    /**
     * @return array<string, mixed>
     */
    private function leer(Response $respuesta): array
    {
        $cuerpo = $respuesta->json();

        if ($respuesta->successful() && is_array($cuerpo)) {
            return $cuerpo;
        }

        $codigo = is_array($cuerpo) ? (string) ($cuerpo['error_code'] ?? '') : '';
        Log::warning('OpenPay rechazó la operación', ['estado' => $respuesta->status(), 'codigo' => $codigo]);

        throw new ErrorDePasarela($this->mensaje($codigo), $codigo === '' ? 'openpay-error' : $codigo);
    }

    /**
     * Códigos de OpenPay en palabras para el cliente.
     */
    private function mensaje(string $codigo): string
    {
        return match ($codigo) {
            '3001' => 'Tu tarjeta fue rechazada. Intenta con otra.',
            '3002' => 'La tarjeta está vencida.',
            '3003' => 'La tarjeta no tiene fondos suficientes.',
            '3004', '3005' => 'El banco rechazó la tarjeta. Llama a tu banco o usa otra.',
            '3006' => 'Esta tarjeta no permite compras en línea.',
            '3008' => 'La tarjeta no se puede usar para esta compra.',
            '3009', '3010' => 'El banco no autorizó la compra.',
            '3012' => 'Tu banco pide autorizar la compra. Llama a tu banco.',
            '1018' => 'El token de la tarjeta ya se usó. Vuelve a capturarla.',
            default => 'No se pudo cobrar con la tarjeta. Intenta de nuevo o usa otra forma de pago.',
        };
    }

    /**
     * Lee un cargo cualquiera del comercio para saber si la llave es válida.
     */
    public function probar(): void
    {
        try {
            $respuesta = $this->peticion()->get($this->ruta('charges'), ['limit' => 1]);
        } catch (ConnectionException) {
            throw new ErrorDePasarela('No hubo conexión con OpenPay. Intenta de nuevo.', 'openpay-no-responde');
        }

        if (! $respuesta->successful()) {
            throw new ErrorDePasarela('OpenPay no aceptó las credenciales. Revisa el comercio, la llave privada y el modo.', 'openpay-credenciales');
        }
    }

    private function peticion(): PendingRequest
    {
        if (! $this->configurado()) {
            throw new ErrorDePasarela('OpenPay no está configurado en esta instalación.', 'openpay-sin-configurar');
        }

        return Http::baseUrl($this->enPruebas() ? 'https://sandbox-api.openpay.mx/v1' : 'https://api.openpay.mx/v1')
            ->timeout(30)
            ->acceptJson()
            ->withBasicAuth((string) config('services.openpay.llave_privada'), '');
    }

    /**
     * Pruebas salvo que se elija producción: un modo vacío nunca cobra de verdad.
     */
    private function enPruebas(): bool
    {
        return config('services.openpay.modo') !== 'live';
    }

    private function ruta(string $recurso): string
    {
        return '/'.rawurlencode((string) config('services.openpay.merchant_id')).'/'.$recurso;
    }
}
