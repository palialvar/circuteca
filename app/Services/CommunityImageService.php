<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\ImageDecoderException;
use Intervention\Image\ImageManager;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Optimiza adjuntos en una carpeta privada, sin publicar rutas ni metadatos de la cámara. */
class CommunityImageService
{
    public function __construct(private ImageManager $images) {}

    /** Devuelve un disco privado; por defecto reutiliza el bucket de perfiles en producción. */
    public function diskName(): string
    {
        $disk = config('filesystems.community_images_disk');
        if ($disk === config('filesystems.book_covers_disk') || config('filesystems.disks.'.$disk.'.visibility') === 'public') {
            throw new LogicException('Las imágenes de publicaciones necesitan almacenamiento privado.');
        }
        return $disk;
    }

    /** Reduce a 1600 píxeles y como máximo 500 KB; guarda con UUID y elimina EXIF. */
    public function store(UploadedFile $file, string $disk): string
    {
        try {
            $image = $this->images->decodePath($file->getPathname());
        } catch (ImageDecoderException) {
            throw ValidationException::withMessages(['image' => 'No pudimos abrir esa imagen. Elegí otra.']);
        }
        $image->scaleDown(width: 1600, height: 1600);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            foreach ([80, 65, 50] as $quality) {
                $contents = (string) $image->encode(new WebpEncoder(quality: $quality, strip: true));
                if ($contents !== '' && strlen($contents) <= 500 * 1024) {
                    $path = 'community-images/'.Str::uuid().'.webp';
                    if (! Storage::disk($disk)->put($path, $contents)) {
                        throw new RuntimeException('No se pudo guardar la imagen del publicación.');
                    }
                    return $path;
                }
            }
            $image->scaleDown(width: max(1, (int) ($image->width() * .8)), height: max(1, (int) ($image->height() * .8)));
        }
        throw ValidationException::withMessages(['image' => 'No pudimos reducir esa imagen. Elegí otra.']);
    }

    /** Sirve el archivo únicamente después de que el controlador autoriza al suscriptor. */
    public function response(?string $path, ?string $disk): StreamedResponse
    {
        abort_unless($path && $disk && str_starts_with($path, 'community-images/'), 404);
        $storage = Storage::disk($disk);
        abort_unless($storage->exists($path), 404);
        return $storage->response($path, 'imagen.webp', [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /** Limpia un archivo si falla la transacción que debía registrar el publicación. */
    public function delete(string $path, string $disk): void
    {
        try {
            if (! Storage::disk($disk)->delete($path)) {
                throw new RuntimeException('No se pudo quitar un adjunto sin uso.');
            }
        } catch (Throwable $error) {
            report($error);
        }
    }
}
