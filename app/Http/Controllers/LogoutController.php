<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Finaliza la sesión autenticada de forma segura.
 */
class LogoutController extends Controller
{
    /**
     * Cierra la sesión, la invalida y devuelve un nuevo token CSRF.
     */
    public function logout(Request $request): JsonResponse
    {
        $endpoint = $request->input('push_endpoint');
        if (is_string($endpoint) && strlen($endpoint) <= 2048) {
            \App\Models\PushSubscription::where('user_id', $request->user()->id)
                ->where('endpoint_hash', hash('sha256', $endpoint))->delete();
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'csrf_token' => csrf_token(),
        ]);
    }
}
