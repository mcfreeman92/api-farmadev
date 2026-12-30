<?php

namespace App\Modules\Integraciones\Api\Recursos;

use App\Models\User;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Sucursales extends Manejador
{
    public function columna(): string
    {
        return 'codigo_almacen';
    }

    public function consulta(): Builder
    {
        return Sucursal::query();
    }

    public function nuevo(string $codigo): Model
    {
        return new Sucursal(['codigo_almacen' => $codigo]);
    }

    public function reglas(Model $fila): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'correo' => ['nullable', 'email', 'max:255'],
            'activa' => ['boolean'],
        ];
    }

    public function presentar(Model $fila): array
    {
        return ['codigo' => $fila->getAttribute('codigo_almacen'), ...$fila->only(['nombre', 'descripcion', 'direccion', 'telefono', 'whatsapp', 'correo', 'activa'])];
    }

    /**
     * Borrarla dejaría a sus clientes sin sucursal.
     */
    public function enUso(Model $fila): ?string
    {
        $usada = User::query()->where('sucursal_id', $fila->getKey())->exists() || Pedido::query()->where('sucursal_id', $fila->getKey())->exists();

        return $usada ? 'La sucursal tiene clientes, usuarios o pedidos. Apágala con activa: false.' : null;
    }
}
