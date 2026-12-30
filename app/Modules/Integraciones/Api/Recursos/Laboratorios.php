<?php

namespace App\Modules\Integraciones\Api\Recursos;

use App\Modules\Catalogo\Laboratorio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Laboratorios extends Manejador
{
    public function columna(): string
    {
        return 'codigo_fabricante';
    }

    public function consulta(): Builder
    {
        return Laboratorio::query();
    }

    public function nuevo(string $codigo): Model
    {
        return new Laboratorio(['codigo_fabricante' => $codigo]);
    }

    public function reglas(Model $fila): array
    {
        return ['nombre' => ['required', 'string', 'max:150'], 'activo' => ['boolean']];
    }

    public function presentar(Model $fila): array
    {
        return ['codigo' => $fila->getAttribute('codigo_fabricante'), ...$fila->only(['nombre', 'activo'])];
    }
}
