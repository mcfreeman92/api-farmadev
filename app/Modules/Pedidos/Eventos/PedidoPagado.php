<?php

namespace App\Modules\Pedidos\Eventos;

use App\Modules\Pedidos\Pedido;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class PedidoPagado
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Pedido $pedido) {}
}
