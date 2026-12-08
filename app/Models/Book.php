<?php

namespace App\Models;

use App\Support\BookTitle;
use App\Support\BookDescription;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Almacena los metadatos compartidos de una edición; no representa un ejemplar físico.
 */
#[Fillable([
    'identity_key',
    'catalog_key',
    'google_volume_id',
    'title',
    'authors',
    'genres',
    'isbn',
    'publisher',
    'published_date',
    'language',
    'description',
    'thumbnail',
    'source_url',
])]
class Book extends Model
{
    protected $hidden = ['catalog_key'];

    protected function description(): Attribute
    {
        return Attribute::make(get: fn (?string $value) => BookDescription::plainText($value));
    }

    /** Presenta los títulos de Google en formato oración conservando el valor original en la base. */
    protected function title(): Attribute
    {
        return Attribute::make(get: fn (?string $value) => $value !== null && $this->google_volume_id
            ? BookTitle::sentenceCase($value)
            : $value);
    }

    /**
     * Define las conversiones de los atributos al leer y guardar el modelo.
     *
     * @return array<string, string> Tipos de conversión por atributo.
     */
    protected function casts(): array
    {
        return [
            'authors' => 'array',
            'genres' => 'array',
        ];
    }

    /**
     * Convierte las portadas almacenadas en una URL y conserva las URLs externas existentes.
     *
     * @return Attribute<string|null, never> Accesor de lectura de la portada.
     */
    protected function thumbnail(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if (
                    $value !== null
                    && str_starts_with($value, 'book-covers/')
                ) {
                    return url(Storage::disk(config('filesystems.book_covers_disk'))->url($value));
                }

                return $value;
            }
        );
    }
}
