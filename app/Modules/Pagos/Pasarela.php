<?php

namespace App\Modules\Pagos;

enum Pasarela: string
{
    case PayPal = 'paypal';
    case OpenPay = 'openpay';
    case Transferencia = 'transferencia';
}
