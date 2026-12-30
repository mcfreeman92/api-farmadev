<?php

namespace App\Modules\Integraciones\Api\Recursos;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cómo se lee y se escribe un recurso desde la API de integración. Cada fila
 * se identifica con un código que conoce el sistema externo, no con el id.
 */
abstract class Manejador
{
    /** Columna con el código. */
    abstract public function columna(): string;

    /**
     * @return Builder<covariant Model>
     */
    abstract public function consulta(): Builder;

    abstract public function nuevo(string $codigo): Model;

    /**
     * Reglas de los campos que acepta. En un alta, los que tienen `required`
     * son obligatorios; en un cambio, lo que no se manda se conserva.
     *
     * @return array<string, list<mixed>>
     */
    abstract public function reglas(Model $fila): array;

    /**
     * @return array<string, mixed>
     */
    abstract public function presentar(Model $fila): array;

    public function buscar(string $codigo): ?Model
    {
        return $this->consulta()->where($this->columna(), $codigo)->first();
    }

    /**
     * Para escribir: también encuentra lo borrado, que al volver a mandarse se restaura.
     */
    public function buscarParaEscribir(string $codigo): ?Model
    {
        $consulta = $this->consulta();

        if (method_exists($consulta->getModel(), 'trashed')) {
            $consulta->withoutGlobalScopes();
        }

        return $consulta->where($this->columna(), $codigo)->first();
    }

    /**
     * @param  array<string, mixed>  $datos  ya validados
     */
    public function guardar(Model $fila, array $datos): void
    {
        $fila->fill($datos)->save();
    }

    /**
     * Motivo por el que no se puede borrar, o null si se puede.
     */
    public function enUso(Model $fila): ?string
    {
        return null;
    }

    public function largoDelCodigo(): int
    {
        return 50;
    }
}
