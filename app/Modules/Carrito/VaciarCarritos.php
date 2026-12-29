<?php

namespace App\Modules\Carrito;

use App\Models\User;

/**
 * Vacía los carritos de todos los clientes. Los carritos nunca se vacían
 * solos; esto solo lo hace un administrador, a propósito.
 */
final class VaciarCarritos
{
    public function __invoke(?User $quien = null): int
    {
        $renglones = CarritoItem::query()->count();
        $clientes = CarritoItem::query()->distinct()->count('user_id');

        CarritoItem::query()->delete();

        activity('carritos')
            ->causedBy($quien)
            ->withProperties(['renglones' => $renglones, 'clientes' => $clientes])
            ->log('Se vaciaron todos los carritos');

        return $renglones;
    }
}
