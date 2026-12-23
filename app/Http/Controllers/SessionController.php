<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Expone el estado de sesión que utiliza el frontend para inicializarse.
 */
class SessionController extends Controller
{
    /**
     * Devuelve el usuario autenticado, si existe, y el token CSRF de la sesión.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user()?->only('id', 'name', 'email', 'is_admin', 'is_subscriber', 'photo_url'),
            'csrf_token' => csrf_token(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
