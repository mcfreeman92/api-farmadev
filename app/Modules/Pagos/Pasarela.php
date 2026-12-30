<?php

namespace App\Modules\Pagos;

use App\Modules\Pagos\Configuracion\CampoPasarela;

/**
 * Formas de pago con integración propia. Para sumar una: agrega el caso, sus
 * campos y su lugar en config(). La pantalla de Pagos, el guardado cifrado y
 * las validaciones salen de aquí.
 */
enum Pasarela: string
{
    case PayPal = 'paypal';
    case OpenPay = 'openpay';
    case Transferencia = 'transferencia';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PayPal => 'PayPal',
            self::OpenPay => 'OpenPay',
            self::Transferencia => 'Transferencia bancaria',
        };
    }

    public function descripcion(): string
    {
        return match ($this) {
            self::PayPal => 'Cobro con cuenta de PayPal o tarjeta.',
            self::OpenPay => 'Cobro con tarjeta y 3D Secure.',
            self::Transferencia => 'El cliente transfiere a tu cuenta y el pago se confirma en el pedido.',
        };
    }

    /**
     * Entrada de config() donde los clientes de cada pasarela leen sus datos.
     */
    public function entrada(): string
    {
        return match ($this) {
            self::PayPal => 'services.paypal',
            self::OpenPay => 'services.openpay',
            self::Transferencia => 'farmadev.transferencia',
        };
    }

    /**
     * Dirección que se da de alta en la pasarela para recibir sus avisos.
     */
    public function rutaDeAvisos(): ?string
    {
        return match ($this) {
            self::PayPal => '/api/callback-paypal',
            self::OpenPay => '/api/webhook/openpay',
            self::Transferencia => null,
        };
    }

    public function sePuedeProbar(): bool
    {
        return $this !== self::Transferencia;
    }

    /**
     * @return list<CampoPasarela>
     */
    public function campos(): array
    {
        $modo = new CampoPasarela('modo', 'Modo', obligatorio: true, opciones: ['sandbox' => 'Pruebas', 'live' => 'Producción']);

        return match ($this) {
            self::PayPal => [
                $modo,
                new CampoPasarela('client_id', 'Client ID', obligatorio: true),
                new CampoPasarela('secret', 'Secret', secreto: true, obligatorio: true),
                new CampoPasarela('webhook_id', 'ID del webhook', paraAvisos: true, ayuda: 'Sin él no se aceptan los avisos de PayPal.'),
            ],
            self::OpenPay => [
                $modo,
                new CampoPasarela('merchant_id', 'ID del comercio', obligatorio: true),
                new CampoPasarela('llave_publica', 'Llave pública', obligatorio: true),
                new CampoPasarela('llave_privada', 'Llave privada', secreto: true, obligatorio: true),
                new CampoPasarela('webhook_usuario', 'Usuario del webhook', paraAvisos: true),
                new CampoPasarela('webhook_contrasena', 'Contraseña del webhook', secreto: true, paraAvisos: true, ayuda: 'El usuario y la contraseña que elijas al dar de alta el webhook en OpenPay.'),
                new CampoPasarela('url_retorno', 'Página de regreso', reglas: ['url:http,https'], ayuda: 'Página de la tienda a la que vuelve el cliente después de 3D Secure.'),
            ],
            self::Transferencia => [
                new CampoPasarela('banco', 'Banco', obligatorio: true),
                new CampoPasarela('beneficiario', 'Beneficiario', obligatorio: true),
                new CampoPasarela('clabe', 'CLABE', obligatorio: true, reglas: ['digits:18']),
            ],
        };
    }
}
