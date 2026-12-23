<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\WelcomeNotification;
use App\Rules\UniqueUsername;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Registra cuentas con los campos permitidos e inicia su sesión.
 */
class RegisterController extends Controller
{
    /**
     * Valida datos y contraseña, controla emails duplicados y regenera la sesión al registrar.
     */
    public function register(Request $request): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower($request->input('email')),
            ]);
        }

        $input = $request->validate([
            'name' => ['bail', 'required', 'string', 'max:100', new UniqueUsername],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'regex:/[0-9]/', 'confirmed'],
            'terms_accepted' => ['accepted'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.string' => 'El nombre debe ser texto.',
            'name.max' => 'El nombre no puede superar los 100 caracteres.',
            'email.required' => 'El email es obligatorio.',
            'email.email' => 'Ingresá un email válido.',
            'email.max' => 'El email no puede superar los 255 caracteres.',
            'email.unique' => 'Este email ya está registrado.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.string' => 'La contraseña debe ser texto.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.regex' => 'La contraseña debe incluir al menos un número.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'terms_accepted.accepted' => 'Debés aceptar los Términos y Condiciones para crear tu cuenta.',
        ]);

        try {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $field = str_contains($exception->getMessage(), 'name_key') ? 'name' : 'email';
            throw ValidationException::withMessages([
                $field => $field === 'name' ? UniqueUsername::MESSAGE : 'Este email ya está registrado.',
            ]);
        }

        Auth::guard()->setRememberDuration(60 * 24 * 30);
        Auth::login($user, true);
        $request->session()->regenerate();

        $user->notify(new WelcomeNotification($user->email));

        return response()->json([
            'user' => $user->fresh()->only('id', 'name', 'email', 'is_admin', 'is_subscriber', 'photo_url'),
            'csrf_token' => csrf_token(),
        ], 201);
    }
}
