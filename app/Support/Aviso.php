<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Regresa a la página anterior con un aviso (toast) en el panel.
 */
final class Aviso
{
    public static function exito(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }

    public static function error(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $mensaje]);

        return back();
    }
}
