<?php

namespace App\Modules\Sistema\Recursos;

use App\Modules\Modulo;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Definición de un catálogo simple del panel: su modelo, sus campos y el
 * módulo cuyos permisos lo protegen.
 */
final class Recurso
{
    /** @var list<string> */
    public array $busqueda = ['nombre'];

    public string $orden = 'nombre';

    public bool $porSucursal = false;

    /** Columna que liga la fila con su sucursal; "id" cuando la fila es la sucursal misma. */
    public string $columnaSucursal = 'sucursal_id';

    /** @var list<array{etiqueta: string, ruta: string}> Enlaces extra por fila; {id} se cambia por el id. */
    public array $acciones = [];

    /** @var (Closure(Model): string)|null */
    public ?Closure $titulo = null;

    /** Cambiarlo es solo de quien ve todas las sucursales. */
    public bool $soloAlcanceGlobal = false;

    /** @var (Closure(Model, array<string, list<int>>): array<string, list<int>>)|null Ajusta la fila y sus relaciones antes de guardar. */
    public ?Closure $antesDeGuardar = null;

    /** @var (Closure(Model): ?string)|null Si devuelve un texto, la fila no se borra y ese es el aviso. */
    public ?Closure $enLugarDeEliminar = null;

    /**
     * @param  class-string<Model>  $modelo
     * @param  list<Campo>  $campos
     */
    public function __construct(
        public readonly string $clave,
        public readonly string $singular,
        public readonly string $plural,
        public readonly string $descripcion,
        public readonly string $modelo,
        public readonly Modulo $modulo,
        public readonly array $campos,
    ) {}

    /**
     * @param  list<string>  $campos
     */
    public function buscarEn(array $campos): self
    {
        $this->busqueda = $campos;

        return $this;
    }

    public function ordenarPor(string $columna): self
    {
        $this->orden = $columna;

        return $this;
    }

    /**
     * La columna sucursal_id limita lo que ve quien tiene alcance de sucursal.
     */
    /**
     * Quien tiene alcance por sucursal solo ve las filas de su sucursal y
     * las globales (columna vacía), y solo cambia las de su sucursal.
     */
    public function porSucursal(string $columna = 'sucursal_id'): self
    {
        $this->porSucursal = true;
        $this->columnaSucursal = $columna;

        return $this;
    }

    public function soloAlcanceGlobal(): self
    {
        $this->soloAlcanceGlobal = true;

        return $this;
    }

    /**
     * @param  Closure(Model, array<string, list<int>>): array<string, list<int>>  $ajuste
     */
    public function antesDeGuardar(Closure $ajuste): self
    {
        $this->antesDeGuardar = $ajuste;

        return $this;
    }

    /**
     * @param  Closure(Model): ?string  $alternativa
     */
    public function enLugarDeEliminar(Closure $alternativa): self
    {
        $this->enLugarDeEliminar = $alternativa;

        return $this;
    }

    public function accion(string $etiqueta, string $ruta): self
    {
        $this->acciones[] = ['etiqueta' => $etiqueta, 'ruta' => $ruta];

        return $this;
    }

    public function permiso(string $accion): string
    {
        return $this->modulo->value.'.'.$accion;
    }

    public function campo(string $nombre): ?Campo
    {
        foreach ($this->campos as $campo) {
            if ($campo->nombre === $nombre) {
                return $campo;
            }
        }

        return null;
    }
}
