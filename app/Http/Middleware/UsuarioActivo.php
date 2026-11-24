<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Un usuario desactivado pierde el acceso de inmediato, aunque ya tuviera la sesión abierta */
class UsuarioActivo
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        // null: recién creado, todavía sin leer de la base
        if ($user && $user->is_active !== null && !$user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? abort(401)
                : redirect()->route('login')->withErrors(['email' => __('Tu cuenta está desactivada. Escríbenos si crees que es un error.')]);
        }

        return $next($request);
    }
}
