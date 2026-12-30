<?php

namespace App\Modules\Pagos\Configuracion;

/**
 * Un dato que pide una pasarela en la pantalla de Pagos.
 */
final readonly class CampoPasarela
{
    /**
     * @param  bool  $secreto  Nunca se manda al navegador; el panel solo sabe si está cargado.
     * @param  bool  $obligatorio  Sin él no se puede encender la pasarela.
     * @param  bool  $paraAvisos  Hace falta para recibir los avisos (webhooks) de la pasarela.
     * @param  list<string>  $reglas  Reglas de validación propias del campo.
     * @param  array<string, string>  $opciones  valor => etiqueta; vacío = texto libre.
     */
    public function __construct(
        public string $clave,
        public string $etiqueta,
        public bool $secreto = false,
        public bool $obligatorio = false,
        public bool $paraAvisos = false,
        public array $reglas = [],
        public array $opciones = [],
        public ?string $ayuda = null,
    ) {}
}
