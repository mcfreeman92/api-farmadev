<?php

namespace App\Modules\Pedidos\Eventos;

use App\Modules\Pedidos\Pedido;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * El pago de un pedido se rechazó o se reembolsó.
 */
final class PagoRevertido
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Pedido $pedido, public readonly bool $reembolso = false) {}
}
