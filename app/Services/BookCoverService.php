<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\ImageDecoderException;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

/**
 * Optimiza y almacena las portadas manuales, con límites de dimensiones y peso final.
 */
class BookCoverService
{
    public const MAX_SIZE_KB = 2048;

    public const MAX_WIDTH = 2000;

    public const MAX_HEIGHT = 3000;

    public const OUTPUT_WIDTH = 800;

    public const OUTPUT_HEIGHT = 1200;

    public const TARGET_BYTES = 300 * 1024;

    /**
     * Recibe el procesador configurado por la integración de Intervention Image con Laravel.
     */
    public function __construct(private ImageManager $images) {}

    /**
     * Valida y optimiza la portada antes de guardarla con un nombre generado en el disco configurado.
     *
     * @throws ValidationException Si la portada no cumple los límites o no se puede decodificar.
     * @throws RuntimeException Si falta soporte de procesamiento o falla el almacenamiento.
     */
    public function store(UploadedFile $cover): string
    {
        Validator::make(
            ['cover' => $cover],
            [
                'cover' => [
                    'required',
                    'file',
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:'.self::MAX_SIZE_KB,
                    'dimensions:max_width='.self::MAX_WIDTH
                        .',max_height='.self::MAX_HEIGHT,
                ],
            ],
            [
                'cover.required' => 'Seleccioná una portada.',
                'cover.file' => 'No se pudo recibir el archivo.',
                'cover.uploaded' => 'No se pudo subir la portada.',
                'cover.image' => 'Seleccioná una imagen válida.',
                'cover.mimes' => 'La portada debe ser JPG, PNG o WebP.',
                'cover.max' => 'La portada no puede superar los 2 MB.',
                'cover.dimensions' => 'La portada no puede superar los 2000 píxeles de ancho ni los 3000 de alto.',
            ]
        )->validate();

        $contents = $this->optimizedContents($cover);
        $path = 'book-covers/'.Str::uuid().'.webp';
        $stored = Storage::disk(config('filesystems.book_covers_disk'))->put($path, $contents);

        if (! $stored) {
            throw new RuntimeException(
                'No se pudo guardar la portada.'
            );
        }

        return $path;
    }

    /**
     * Decodifica, orienta y reduce la imagen hasta obtener un WebP dentro del peso permitido.
     *
     * @throws ValidationException Si la imagen no puede procesarse dentro de los límites permitidos.
     * @throws RuntimeException Si falta soporte de procesamiento o falla la conversión.
     */
    private function optimizedContents(UploadedFile $cover): string
    {
        if (! $this->images->driver->supports('webp')) {
            throw new RuntimeException('El servidor necesita soporte WebP para preparar portadas.');
        }

        try {
            $source = $this->images->decodePath($cover->getPathname());
        } catch (ImageDecoderException) {
            throw ValidationException::withMessages(['cover' => 'No pudimos abrir esa imagen. Elegí otra portada.']);
        }

        // La orientación EXIF se aplica al decodificar; scaleDown conserva proporciones y no amplía.
        $source->scaleDown(width: self::OUTPUT_WIDTH, height: self::OUTPUT_HEIGHT);
        $width = $source->width();
        $height = $source->height();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $resized = clone $source;
            $resized->scaleDown(width: $width, height: $height);

            foreach ([82, 72, 62] as $quality) {
                $contents = (string) $resized->encode(new WebpEncoder(quality: $quality, strip: true));

                if ($contents === '') {
                    throw new RuntimeException('No se pudo generar la portada.');
                }

                if (strlen($contents) <= self::TARGET_BYTES) {
                    return $contents;
                }
            }

            $width = max(1, (int) floor($width * 0.85));
            $height = max(1, (int) floor($height * 0.85));
        }

        throw ValidationException::withMessages(['cover' => 'No pudimos reducir esa imagen lo suficiente. Elegí otra portada.']);
    }

    /**
     * Intenta quitar una portada sin uso y reporta los errores de almacenamiento.
     */
    public function delete(?string $path): void
    {
        if ($path === null) {
            return;
        }

        try {
            $deleted = Storage::disk(config('filesystems.book_covers_disk'))->delete($path);

            if (! $deleted) {
                throw new RuntimeException(
                    'No se pudo eliminar una portada sin uso.'
                );
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
