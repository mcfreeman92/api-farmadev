<?php

namespace App\Modules\Integraciones\Api\Recursos;

use App\Modules\Catalogo\Categoria;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Categorias extends Manejador
{
    public function columna(): string
    {
        return 'codigo_externo';
    }

    public function consulta(): Builder
    {
        return Categoria::query();
    }

    public function nuevo(string $codigo): Model
    {
        return new Categoria(['codigo_externo' => $codigo]);
    }

    public function reglas(Model $fila): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'orden' => ['integer', 'min:0', 'max:1000000'],
            'activa' => ['boolean'],
        ];
    }

    public function presentar(Model $fila): array
    {
        return ['codigo' => $fila->getAttribute('codigo_externo'), ...$fila->only(['nombre', 'descripcion', 'orden', 'activa'])];
    }
}
