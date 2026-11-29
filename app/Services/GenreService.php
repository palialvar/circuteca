<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Normaliza las categorías temáticas utilizadas como géneros dentro de Circuteca.
 */
class GenreService
{
    /**
     * Filtra textos válidos, normaliza espacios y limita los géneros sin repetirlos.
     *
     * @return list<string> Géneros normalizados y sin duplicados.
     */
    public function normalize(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $genres = [];
        $seen = [];

        foreach ($values as $value) {
            if (! is_string($value)) {
                continue;
            }

            $genre = Str::squish($value);

            if ($genre === '') {
                continue;
            }

            $key = Str::lower($genre);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $genres[] = $genre;
        }

        return $genres;
    }
}