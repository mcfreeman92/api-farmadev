<?php

namespace App\Modules\Pagos;

enum EstadoTransaccion: string
{
    case Pendiente = 'pendiente';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
    case Reembolsado = 'reembolsado';
}
