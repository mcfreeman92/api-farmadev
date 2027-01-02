<?php

namespace App\Modules\Lealtad;

enum EstadoCanje: string
{
    case Solicitado = 'solicitado';
    case Aprobado = 'aprobado';
    case EnPreparacion = 'en_preparacion';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';
    case Rechazado = 'rechazado';

    public function nombre(): string
    {
        return match ($this) {
            self::Solicitado => 'Solicitado',
            self::Aprobado => 'Aprobado',
            self::EnPreparacion => 'En preparación',
            self::Entregado => 'Entregado',
            self::Cancelado => 'Cancelado',
            self::Rechazado => 'Rechazado',
        };
    }

    /**
     * Lo que puede marcar quien solo atiende una sucursal. Aprobar, rechazar
     * y cancelar es de quien ve todas (como en Luin).
     */
    public function loMarcaUnaSucursal(): bool
    {
        return in_array($this, [self::EnPreparacion, self::Entregado], true);
    }

    /** El canje sigue abierto y tiene puntos apartados. */
    public function abierto(): bool
    {
        return in_array($this, [self::Solicitado, self::Aprobado, self::EnPreparacion], true);
    }
}
