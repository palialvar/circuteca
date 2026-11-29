<?php

namespace App\Services;

use App\Models\User;
use App\Rules\UniqueUsername;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Actualiza el perfil de forma atómica y administra las fotos reemplazadas o descartadas.
 */
class ProfileUpdateService
{
    /**
     * Recibe los servicios que esta clase necesita mediante inyección de dependencias.
     */
    public function __construct(private ProfilePhotoService $photos) {}

    /**
     * Guarda datos validados, registra actividad y limpia archivos si la operación falla o reemplaza la foto.
     *
     * @param  array<string, mixed>  $input  Datos previamente validados por el controlador.
     */
    public function update(User $user, array $input): User
    {
        $newPhoto = null;
        $oldPhoto = null;

        try {
            if (isset($input['photo'])) {
                $newPhoto = $this->photos->store($input['photo']);
            }

            $updated = DB::transaction(function () use (
                $user,
                $input,
                $newPhoto,
                &$oldPhoto
            ) {
                $current = User::whereKey($user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $oldPhoto = $current->photo_path;

                $emailChanged = $input['email'] !== $current->email;

                if ($emailChanged && ! Hash::check(
                    $input['current_password'] ?? '',
                    $current->password
                )) {
                    throw ValidationException::withMessages([
                        'current_password' => 'Ingresá tu contraseña actual para cambiar el email.',
                    ]);
                }

                $current->fill([
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'location' => ($input['location'] ?? '') ?: null,
                ]);

                if ($newPhoto !== null) {
                    $current->photo_path = $newPhoto;
                } elseif (! empty($input['remove_photo'])) {
                    $current->photo_path = null;
                }

                $changedFields = array_values(array_diff(array_keys($current->getDirty()), ['name_key']));

                if ($emailChanged) {
                    $current->forceFill([
                        'email_verified_at' => null,
                    ]);
                }

                if ($current->isDirty()) {
                    $current->save();

                    $current->activities()->create([
                        'type' => 'profile.updated',
                        'description' => 'Actualizaste tu perfil.',
                        'metadata' => [
                            'fields' => $changedFields,
                        ],
                    ]);
                }

                return $current;
            }, 3);
        } catch (Throwable $exception) {
            $this->photos->delete($newPhoto ?: null);

            if ($exception instanceof UniqueConstraintViolationException) {
                $field = str_contains($exception->getMessage(), 'name_key') ? 'name' : 'email';
                throw ValidationException::withMessages([
                    $field => $field === 'name' ? UniqueUsername::MESSAGE : 'No se pudo completar la actualización. Verificá que el email no esté registrado.',
                ]);
            }

            throw $exception;
        }

        if ($oldPhoto && $oldPhoto !== $updated->photo_path) {
            $this->photos->delete($oldPhoto);
        }

        return $updated;
    }
}
