<?php

namespace App\Modules\Integraciones\Api\Recursos;

use App\Modules\Catalogo\PrincipioActivo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

final class PrincipiosActivos extends Manejador
{
    public function columna(): string
    {
        return 'nombre';
    }

    public function consulta(): Builder
    {
        return PrincipioActivo::query();
    }

    public function nuevo(string $codigo): Model
    {
        return new PrincipioActivo(['nombre' => $codigo]);
    }

    /**
     * El código es el nombre; mandar otro en nombre lo renombra.
     */
    public function reglas(Model $fila): array
    {
        return ['nombre' => ['string', 'max:150', Rule::unique('principios_activos', 'nombre')->ignore($fila->getKey())]];
    }

    public function presentar(Model $fila): array
    {
        return ['codigo' => $fila->getAttribute('nombre')];
    }

    public function largoDelCodigo(): int
    {
        return 150;
    }
}
