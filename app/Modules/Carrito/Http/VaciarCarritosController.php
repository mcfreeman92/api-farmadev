<?php

namespace App\Modules\Carrito\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Carrito\VaciarCarritos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class VaciarCarritosController extends Controller
{
    public function __invoke(Request $request, VaciarCarritos $vaciar): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User && $usuario->esAdministrador(), 403);

        $request->validate(['confirmacion' => ['required', 'in:VACIAR']]);

        $renglones = $vaciar($usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se vaciaron los carritos ({$renglones} productos)."]);

        return back();
    }
}
