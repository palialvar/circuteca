<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Verifica el permiso actual en cada petición, incluso para archivos privados. */
class EnsureSubscriber
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_active && ($user->is_subscriber || $user->is_admin), 403,
            'Comunidad está disponible para suscriptores.');
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
