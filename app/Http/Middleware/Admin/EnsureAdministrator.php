<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe las rutas administrativas a cuentas con rol de administrador.
 */
class EnsureAdministrator
{
    /**
     * Comprueba el permiso administrativo antes de continuar con la solicitud.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isActiveAdministrator()) {
            throw new AuthorizationException('Solo los administradores pueden acceder a este panel.');
        }

        return $next($request);
    }
}
