<?php

namespace App\Modules\Sistema\Recursos;

use Closure;

/**
 * Un campo del formulario de un catálogo simple.
 */
final class Campo
{
    /** @var list<mixed> */
    public array $reglas = [];

    public bool $requerido = false;

    public ?string $ayuda = null;

    public bool $enListado = false;

    /** @var (Closure(): list<array{valor: string, nombre: string}>)|null */
    public ?Closure $opciones = null;

    public ?string $ninguno = null;

    public ?string $relacion = null;

    public mixed $porDefecto = null;

    /** Ruta del panel donde se buscan las opciones (tipo buscador). */
    public ?string $url = null;

    public ?string $tabla = null;

    private function __construct(
        public readonly string $nombre,
        public readonly string $etiqueta,
        public readonly string $tipo,
    ) {}

    public static function texto(string $nombre, string $etiqueta, int $maximo = 255): self
    {
        return (new self($nombre, $etiqueta, 'texto'))->reglas(['string', 'max:'.$maximo]);
    }

    public static function area(string $nombre, string $etiqueta, int $maximo = 5000): self
    {
        return (new self($nombre, $etiqueta, 'area'))->reglas(['string', 'max:'.$maximo]);
    }

    public static function enlace(string $nombre, string $etiqueta): self
    {
        return (new self($nombre, $etiqueta, 'texto'))->reglas(['string', 'max:500', 'regex:/^(https:\/\/|\/)/'])
            ->ayuda('Dirección https:// o ruta del front que empieza con /.');
    }

    public static function entero(string $nombre, string $etiqueta, int $minimo = 0): self
    {
        $campo = (new self($nombre, $etiqueta, 'numero'))->reglas(['integer', 'min:'.$minimo]);
        $campo->porDefecto = 0;

        return $campo;
    }

    public static function decimal(string $nombre, string $etiqueta, float $minimo = 0): self
    {
        return (new self($nombre, $etiqueta, 'decimal'))->reglas(['numeric', 'min:'.$minimo]);
    }

    public static function casilla(string $nombre, string $etiqueta, bool $porDefecto = true): self
    {
        $campo = (new self($nombre, $etiqueta, 'casilla'))->reglas(['boolean']);
        $campo->porDefecto = $porDefecto;

        return $campo;
    }

    public static function fecha(string $nombre, string $etiqueta): self
    {
        return (new self($nombre, $etiqueta, 'fecha'))->reglas(['date_format:Y-m-d']);
    }

    public static function fechaHora(string $nombre, string $etiqueta): self
    {
        return (new self($nombre, $etiqueta, 'fechahora'))->reglas(['date']);
    }

    public static function imagen(string $nombre, string $etiqueta): self
    {
        return (new self($nombre, $etiqueta, 'imagen'))->reglas(['image', 'mimes:jpg,jpeg,png,webp', 'max:2048']);
    }

    /**
     * @param  Closure(): list<array{valor: string, nombre: string}>  $opciones
     */
    public static function opcion(string $nombre, string $etiqueta, Closure $opciones, ?string $ninguno = null): self
    {
        $campo = new self($nombre, $etiqueta, 'select');
        $campo->opciones = $opciones;
        $campo->ninguno = $ninguno;

        return $campo;
    }

    /**
     * Varios valores de una relación muchos a muchos.
     *
     * @param  Closure(): list<array{valor: string, nombre: string}>  $opciones
     */
    public static function varios(string $relacion, string $etiqueta, Closure $opciones): self
    {
        $campo = (new self($relacion, $etiqueta, 'varios'))->reglas(['array']);
        $campo->opciones = $opciones;
        $campo->relacion = $relacion;
        $campo->porDefecto = [];

        return $campo;
    }

    /**
     * Varios valores de una relación con demasiadas opciones para listarlas:
     * se buscan en el servidor.
     */
    public static function buscador(string $relacion, string $etiqueta, string $url, string $tabla): self
    {
        $campo = (new self($relacion, $etiqueta, 'buscador'))->reglas(['array']);
        $campo->url = $url;
        $campo->tabla = $tabla;
        $campo->relacion = $relacion;
        $campo->porDefecto = [];

        return $campo;
    }

    /**
     * @param  list<mixed>  $reglas
     */
    public function reglas(array $reglas): self
    {
        $this->reglas = [...$this->reglas, ...$reglas];

        return $this;
    }

    public function requerido(bool $requerido = true): self
    {
        $this->requerido = $requerido;

        return $this;
    }

    public function ayuda(string $ayuda): self
    {
        $this->ayuda = $ayuda;

        return $this;
    }

    public function porDefecto(mixed $valor): self
    {
        $this->porDefecto = $valor;

        return $this;
    }

    public function enListado(): self
    {
        $this->enListado = true;

        return $this;
    }

    /**
     * @return list<array{valor: string, nombre: string}>
     */
    public function listaDeOpciones(): array
    {
        return $this->opciones === null ? [] : ($this->opciones)();
    }

    /**
     * @return array<string, mixed>
     */
    public function paraFormulario(): array
    {
        return [
            'nombre' => $this->nombre,
            'etiqueta' => $this->etiqueta,
            'tipo' => $this->tipo,
            'requerido' => $this->requerido,
            'ayuda' => $this->ayuda,
            'opciones' => $this->listaDeOpciones(),
            'ninguno' => $this->ninguno,
            'url' => $this->url,
        ];
    }
}
