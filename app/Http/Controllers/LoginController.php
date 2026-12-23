<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Autentica cuentas activas mediante la sesión de Laravel.
 */
class LoginController extends Controller
{
    /**
     * Valida credenciales, regenera la sesión y devuelve el usuario y su token CSRF.
     */
    public function login(Request $request): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower($request->input('email')),
            ]);
        }

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'El email es obligatorio.',
            'email.email' => 'Ingresá un email válido.',
            'email.max' => 'El email no puede superar los 255 caracteres.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.string' => 'La contraseña debe ser texto.',
        ]);

        Auth::guard()->setRememberDuration(60 * 24 * 30);
        if (! Auth::attempt([...$credentials, 'is_active' => true], true)) {
            throw ValidationException::withMessages([
                'email' => 'Email o contraseña incorrectos.',
            ]);
        }

        $request->session()->regenerate();

        return response()->json([
            'user' => $request->user()->only('id', 'name', 'email', 'is_admin', 'is_subscriber', 'photo_url'),
            'csrf_token' => csrf_token(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
