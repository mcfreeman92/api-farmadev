<?php

namespace App\Modules\ApiLegado;

use App\Models\User;
use App\Modules\Carrito\Favorito;

/**
 * Datos del cliente que atiende la petición (o del cliente a cuyo nombre
 * opera un vendedor), calculados una sola vez por petición.
 */
final class ContextoCliente
{
    /** @var array<int, true>|null */
    private ?array $favoritos = null;

    public function __construct(private readonly ?User $user) {}

    public function user(): ?User
    {
        return $this->user;
    }

    /**
     * Sucursal donde compra el cliente (regla 11). Sin sesión, la primera.
     */
    public function sucursalId(): int
    {
        return $this->user->sucursal_id ?? 1;
    }

    public function esFavorito(int $productoId): bool
    {
        if ($this->user === null) {
            return false;
        }

        $this->favoritos ??= array_fill_keys(
            Favorito::query()->where('user_id', $this->user->id)->pluck('producto_id')->all(),
            true,
        );

        return isset($this->favoritos[$productoId]);
    }
}
