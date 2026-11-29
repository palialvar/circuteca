<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gestiona la recuperación de contraseña con el broker de Laravel.
 */
class PasswordResetController extends Controller
{
    /**
     * Solicita el enlace de recuperación sin revelar si el email corresponde a una cuenta.
     */
    public function sendLink(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $input = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Ingresá tu email.',
            'email.email' => 'Ingresá un email válido.',
            'email.max' => 'El email no puede superar los 255 caracteres.',
        ]);

        Password::sendResetLink($input);

        return response()->json([
            'message' => 'Si el email está registrado, recibirás un enlace para restablecer tu contraseña. Si ya lo solicitaste, esperá unos minutos.',
        ]);
    }

    /**
     * Verifica el token, cambia la contraseña e invalida las sesiones de base de datos del usuario.
     */
    public function reset(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);

        $input = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'regex:/[0-9]/', 'confirmed'],
        ], [
            'token.required' => 'El enlace no es válido.',
            'token.string' => 'El enlace no es válido.',
            'token.max' => 'El enlace no es válido.',
            'email.required' => 'Ingresá tu email.',
            'email.email' => 'Ingresá un email válido.',
            'email.max' => 'El email no puede superar los 255 caracteres.',
            'password.required' => 'Ingresá una nueva contraseña.',
            'password.string' => 'La contraseña debe ser texto.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.regex' => 'La contraseña debe incluir al menos un número.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $status = DB::transaction(function () use ($input) {
            return Password::reset(
                $input,
                function (User $user, string $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => Str::random(60),
                    ])->save();

                    if (config('session.driver') === 'database') {
                        DB::table(config('session.table', 'sessions'))
                            ->where('user_id', $user->id)
                            ->delete();
                    }

                    event(new PasswordReset($user));
                }
            );
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'El enlace no es válido o ya venció. Solicitá uno nuevo.',
            ]);
        }

        return response()->json([
            'message' => 'Actualizaste tu contraseña. Ya podés ingresar con la nueva.',
        ]);
    }

    /**
     * Convierte el email a minúsculas antes de validarlo.
     */
    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower($request->input('email')),
            ]);
        }
    }
}
