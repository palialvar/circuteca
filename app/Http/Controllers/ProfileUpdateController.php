<?php

namespace App\Http\Controllers;

use App\Rules\UniqueUsername;
use App\Services\ProfileUpdateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Valida la edición del perfil y los cambios de su foto.
 */
class ProfileUpdateController extends Controller
{
    /**
     * Valida los campos propios y exige la contraseña actual cuando cambia el email.
     */
    public function update(
        Request $request,
        ProfileUpdateService $updater
    ): JsonResponse {
        $user = $request->user();

        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }

        $input = $request->validate([
            'name' => ['bail', 'required', 'string', 'max:100', new UniqueUsername($user->id)],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'location' => ['nullable', 'string', 'max:100'],
            'current_password' => [
                Rule::requiredIf(
                    fn () => $request->input('email') !== $user->email
                ),
                'nullable', 'string', 'current_password:web',
            ],
            'photo' => [
                'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048',
                Rule::prohibitedIf(fn () => $request->boolean('remove_photo')),
            ],
            'remove_photo' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre no puede superar los 100 caracteres.',
            'email.required' => 'El email es obligatorio.',
            'email.email' => 'Ingresá un email válido.',
            'email.unique' => 'Este email ya está registrado.',
            'location.max' => 'La ubicación no puede superar los 100 caracteres.',
            'current_password.required' => 'Ingresá tu contraseña actual para cambiar el email.',
            'current_password.current_password' => 'La contraseña actual no es correcta.',
            'photo.image' => 'Seleccioná una imagen válida.',
            'photo.mimes' => 'La foto debe ser JPG, PNG o WebP.',
            'photo.max' => 'La foto no puede superar los 2 MB.',
            'photo.prohibited' => 'No podés subir y quitar la foto al mismo tiempo.',
            'remove_photo.boolean' => 'La opción para quitar la foto no es válida.',
        ]);

        $updated = $updater->update($user, $input);

        return response()->json([
            'message' => 'Tu perfil se actualizó correctamente.',
            'user' => $updated->only('id', 'name', 'email', 'location', 'photo_url'),
        ]);
    }
}
