<?php

namespace App\Modules\Sistema\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Saca del panel a quien perdió el acceso (desactivado o sin acceso.panel)
 * aunque tenga una sesión abierta.
 */
class AsegurarAccesoPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->puedeEntrarAlPanel()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => __('Tu cuenta no tiene acceso al panel.'),
            ]);
        }

        return $next($request);
    }
}
