<?php

namespace App\Http\Controllers;

use Inertia\Inertia;

abstract class Controller
{
    /**
     * Mensaje breve que el panel muestra como aviso (toast) tras redirigir.
     *
     * @param  'success'|'error'|'info'|'warning'  $tipo
     */
    protected function aviso(string $mensaje, string $tipo = 'success'): void
    {
        Inertia::flash('toast', ['type' => $tipo, 'message' => $mensaje]);
    }
}
