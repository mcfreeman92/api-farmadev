<?php

namespace App\Modules\Lealtad;

enum TipoMovimiento: string
{
    case Acumulacion = 'acumulacion';
    case Canje = 'canje';
    case Reserva = 'reserva';
    case Liberacion = 'liberacion';
    case Vencimiento = 'vencimiento';
    case Ajuste = 'ajuste';
    case ReversoCancelacion = 'reverso_cancelacion';
    case ReversoDevolucion = 'reverso_devolucion';
}
