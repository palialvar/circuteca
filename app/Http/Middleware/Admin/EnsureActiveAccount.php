<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Impide conservar una sesión autenticada con una cuenta desactivada.
 */
class EnsureActiveAccount
{
    /**
     * Invalida la sesión de una cuenta desactivada o continúa con la solicitud.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json([
                'message' => 'Tu cuenta está desactivada. Contactá a la administración.',
            ], 401);
        }

        return $next($request);
    }
}
