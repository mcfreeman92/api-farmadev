<?php

namespace App\Modules\Inventario;

use App\Models\User;
use App\Modules\Precios\Precio;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Único lugar que cambia la existencia de un producto en una sucursal y
 * deja el movimiento registrado.
 */
final class Existencias
{
    /**
     * Mueve la existencia. Entrada suma, salida resta y ajuste o
     * sincronización la fijan en $cantidad.
     */
    public function mover(int $productoId, int $sucursalId, TipoMovimiento $tipo, int $cantidad, ?string $motivo = null, ?User $quien = null): ?Movimiento
    {
        if ($cantidad < 0) {
            throw new InvalidArgumentException('La cantidad no puede ser negativa.');
        }

        return DB::transaction(function () use ($productoId, $sucursalId, $tipo, $cantidad, $motivo, $quien) {
            $precio = Precio::query()->lockForUpdate()->firstOrCreate(
                ['producto_id' => $productoId, 'sucursal_id' => $sucursalId],
                ['precio' => null, 'existencia' => 0],
            );
            $anterior = (int) $precio->existencia;

            $nueva = match ($tipo) {
                TipoMovimiento::Entrada => $anterior + $cantidad,
                TipoMovimiento::Salida => max(0, $anterior - $cantidad),
                TipoMovimiento::Ajuste, TipoMovimiento::Sincronizacion => $cantidad,
            };

            if ($nueva === $anterior) {
                return null;
            }

            $precio->update(['existencia' => $nueva]);

            return Movimiento::query()->create([
                'producto_id' => $productoId,
                'sucursal_id' => $sucursalId,
                'tipo' => $tipo,
                'cantidad' => $nueva - $anterior,
                'existencia_anterior' => $anterior,
                'existencia_nueva' => $nueva,
                'motivo' => $motivo,
                'user_id' => $quien?->id,
            ]);
        });
    }
}
