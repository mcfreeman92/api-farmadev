<?php

namespace App\Modules\Clientes;

/**
 * Regla 12: los registros hechos por el cliente esperan aprobación.
 */
enum EstadoCliente: string
{
    case Pendiente = 'pendiente';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
}
