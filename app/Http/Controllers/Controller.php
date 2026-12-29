<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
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

    /**
     * Usuario de la sesión; las rutas del panel siempre lo tienen.
     */
    protected function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
