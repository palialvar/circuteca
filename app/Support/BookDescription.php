<?php

namespace App\Support;

/** Convierte las entidades HTML de la sinopsis en texto para mostrar con escape. */
class BookDescription
{
    public static function plainText(?string $value): ?string
    {
        return $value === null ? null : html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
