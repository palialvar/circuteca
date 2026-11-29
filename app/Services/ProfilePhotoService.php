<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Almacena y sirve fotos de perfil desde un disco privado separado de las portadas.
 */
class ProfilePhotoService
{
    /**
     * Guarda la imagen validada en la carpeta de perfiles y devuelve su ruta relativa.
     *
     * @throws RuntimeException Si el almacenamiento no permite guardar la foto.
     */
    public function store(UploadedFile $photo): string
    {
        $path = $photo->store('profile-photos', $this->diskName());

        if ($path === false) {
            throw new RuntimeException('No se pudo guardar la foto.');
        }

        return $path;
    }

    /**
     * Intenta eliminar una foto sin uso y reporta los fallos sin interrumpir la operación principal.
     */
    public function delete(?string $path): void
    {
        if (! $path) {
            return;
        }

        try {
            if (! $this->disk()->delete($path)) {
                throw new RuntimeException('No se pudo eliminar una foto de perfil sin uso.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Verifica la ruta y el tipo de imagen antes de servirla con cabeceras de privacidad.
     */
    public function response(?string $path): StreamedResponse
    {
        abort_unless($path && str_starts_with($path, 'profile-photos/'), 404);

        $disk = $this->disk();
        abort_unless($disk->exists($path), 404);

        $mimeType = $disk->mimeType($path);
        abort_unless(in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        // Funciona con archivos locales y remotos, sin usar una ruta física.
        return $disk->response($path, null, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Obtiene el adaptador de almacenamiento privado configurado para las fotos de perfil.
     */
    private function disk(): FilesystemAdapter
    {
        return Storage::disk($this->diskName());
    }

    /**
     * Devuelve el disco de perfiles y rechaza una configuración pública o compartida con portadas.
     *
     * @throws LogicException Si el disco no preserva la separación y privacidad de las fotos.
     */
    private function diskName(): string
    {
        $name = config('filesystems.profile_photos_disk');

        if ($name === config('filesystems.book_covers_disk')
            || config('filesystems.disks.'.$name.'.visibility') === 'public') {
            throw new LogicException('Las fotos de perfil necesitan un disco privado separado de las portadas.');
        }

        return $name;
    }
}
