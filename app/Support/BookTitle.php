<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Ajusta la presentación de títulos sin modificar los metadatos originales del catálogo. */
class BookTitle
{
    /** Convierte los títulos en mayúsculas a formato oración, incluidos ordinales como 1a. */
    public static function sentenceCase(string $title): string
    {
        $letters = preg_replace('/\d+\s*[ao]\b/iu', '', $title);

        if (Str::upper($letters) !== $letters || Str::lower($letters) === $letters) {
            return $title;
        }

        $lowercase = Str::lower($title);

        return preg_replace_callback('/\p{L}/u', fn (array $match) => Str::upper($match[0]), $lowercase, 1);
    }
}
