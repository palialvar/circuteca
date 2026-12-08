<?php

namespace App\Services;

use App\Models\Book;
use App\Support\BookDescription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Normaliza metadatos y reutiliza ediciones existentes en el catálogo compartido.
 */
class BookImportService
{
    /**
     * Recibe los servicios que esta clase necesita mediante inyección de dependencias.
     */
    public function __construct(
        private GoogleBooksService $google,
        private IsbnService $isbn,
        private GenreService $genres
    ) {}

    /**
     * Recupera los metadatos locales de un volumen o los consulta en Google Books si no existe.
     *
     * @return array<string, mixed>
     */
    public function getMetadata(string $volumeId): array
    {
        $existing = Book::where('google_volume_id', $volumeId)->orderBy('id')->first();
        if ($existing) {
            return $this->localMetadata($existing);
        }
        $volume = $this->google->find($volumeId);

        return $this->metadataFromVolume($volume, $volumeId);
    }

    /**
     * Resuelve una selección por book_id local o por volume_id de Google Books.
     *
     * @param array<string, mixed> $input Datos previamente validados por el controlador.
     * @return array<string, mixed>
     */
    public function resolveMetadata(array $input): array
    {
        return isset($input['book_id'])
            ? $this->localMetadata(Book::findOrFail($input['book_id']))
            : $this->getMetadata($input['volume_id']);
    }

    /**
     * Construye los metadatos de una edición local conservando la referencia interna de su portada.
     *
     * @return array<string, mixed>
     */
    public function localMetadata(Book $book): array
    {
        $metadata = Arr::only($book->getAttributes(), [
            'identity_key', 'google_volume_id', 'title', 'isbn', 'publisher',
            'published_date', 'language', 'description', 'thumbnail', 'source_url',
        ]) + ['authors' => $book->authors ?? [], 'genres' => $book->genres ?? []];
        if (empty($metadata['isbn']) && empty($metadata['google_volume_id'])) {
            $metadata['identity_key'] = $this->manualIdentity($metadata);
        }

        return $metadata;
    }

    /**
     * Verifica el volumen y transforma los campos de Google Books al formato del catálogo.
     *
     * @param array<string, mixed> $volume Respuesta del volumen obtenida de Google Books.
     * @return array<string, mixed>
     */
    public function metadataFromVolume(array $volume, string $volumeId): array
    {
        $info = $volume['volumeInfo'] ?? [];

        if (
            ($volume['id'] ?? null) !== $volumeId
            || empty($info['title'])
        ) {
            throw new HttpException(
                422,
                'No pudimos verificar este libro.'
            );
        }

        $isbn = $this->isbn->normalize(
            $info['industryIdentifiers'] ?? []
        );

        $image = $info['imageLinks']['thumbnail'] ?? null;

        return [
            'identity_key' => $isbn
                ? 'isbn:'.$isbn
                : 'google:'.$volumeId,

            'google_volume_id' => $volumeId,

            'language' => isset($info['language']) && is_string($info['language'])
                ? Str::limit(trim($info['language']), 100, '') : null,

            'title' => Str::limit(
                $info['title'],
                500,
                ''
            ),

            'authors' => array_values(
                array_filter(
                    $info['authors'] ?? [],
                    'is_string'
                )
            ),

            'genres' => $this->genres->normalize(
                $info['categories'] ?? []
            ),

            'isbn' => $isbn,

            'publisher' => isset($info['publisher'])
                ? Str::limit($info['publisher'], 500, '')
                : null,

            'published_date' => isset($info['publishedDate'])
                ? Str::limit($info['publishedDate'], 30, '')
                : null,

            'description' => isset($info['description'])
                ? BookDescription::plainText($info['description'])
                : null,

            'thumbnail' => $image
                ? preg_replace('/^http:/i', 'https:', $image)
                : null,

            'source_url' => 'https://books.google.com/books?id='
                .rawurlencode($volumeId),
        ];
    }

    /**
     * Resuelve la edición compartida para agregar un nuevo ejemplar a la biblioteca.
     *
     * @param array<string, mixed> $metadata Metadatos bibliográficos normalizados del catálogo.
     */
    public function createForLibrary(array $metadata): Book
    {
        return $this->findOrCreate($metadata);
    }

    /**
     * Reutiliza o crea la edición y resuelve conflictos de unicidad de su clave de catálogo.
     *
     * @param array<string, mixed> $metadata Metadatos bibliográficos normalizados del catálogo.
     */
    public function findOrCreate(array $metadata): Book
    {
        $key = $metadata['identity_key'];
        $existing = $this->findExisting($metadata);

        if ($existing) {
            if ($existing->catalog_key !== null) {
                return $existing;
            }
            try {
                DB::transaction(fn () => $existing->update(['catalog_key' => $key]));

                return $existing;
            } catch (UniqueConstraintViolationException) {
                return Book::where('catalog_key', $key)->firstOrFail();
            }
        }

        return Book::firstOrCreate(['catalog_key' => $key], $metadata);
    }

    /**
     * Busca una edición equivalente y prioriza la que ya tiene una clave de catálogo.
     *
     * @param array<string, mixed> $metadata Metadatos bibliográficos normalizados del catálogo.
     */
    public function findExisting(array $metadata): ?Book
    {
        return $this->matchingBooks($metadata)
            ->orderByRaw('CASE WHEN catalog_key IS NULL THEN 1 ELSE 0 END')->orderBy('id')->first();
    }

    /**
     * Devuelve los identificadores de ediciones equivalentes, incluidas las entradas anteriores del catálogo.
     *
     * @param array<string, mixed> $metadata Metadatos bibliográficos normalizados del catálogo.
     * @return list<int> Identificadores de las ediciones equivalentes.
     */
    public function matchingBookIds(array $metadata): array
    {
        return $this->matchingBooks($metadata)->pluck('id')->all();
    }

    /**
     * Construye la consulta de coincidencias por identidad, volumen o metadatos manuales.
     *
     * @param array<string, mixed> $metadata Metadatos bibliográficos normalizados del catálogo.
     * @return Builder<Book> Consulta de ediciones equivalentes.
     */
    private function matchingBooks(array $metadata): Builder
    {
        $key = $metadata['identity_key'];
        $query = Book::where(function ($query) use ($metadata, $key) {
            $query->where('catalog_key', $key)->orWhere('identity_key', $key);
            if (! empty($metadata['google_volume_id'])) {
                $query->orWhere('google_volume_id', $metadata['google_volume_id']);
            }
        });

        if (str_starts_with($key, 'manual:')) {
            $legacyIds = Book::whereNull('isbn')->whereNull('google_volume_id')
                ->whereRaw('LOWER(title) = ?', [Str::lower(Str::squish($metadata['title']))])
                ->get()->filter(fn (Book $book) => $this->manualIdentity($this->localMetadata($book)) === $key)
                ->pluck('id')->all();
            $query->orWhereIn('id', $legacyIds);
        }

        return $query;
    }

    /**
     * Genera una identidad estable a partir del título, autores, editorial y fecha de publicación.
     *
     * @param array<string, mixed> $metadata Metadatos bibliográficos normalizados del catálogo.
     * @throws \JsonException Si los metadatos no se pueden codificar para generar su identidad.
     */
    public function manualIdentity(array $metadata): string
    {
        $authors = array_map(fn ($author) => Str::lower(Str::squish($author)), $metadata['authors'] ?? []);
        $authors = array_values(array_unique($authors));
        sort($authors, SORT_STRING);

        return 'manual:'.hash('sha256', json_encode([
            Str::lower(Str::squish($metadata['title'])), $authors,
            Str::lower(Str::squish($metadata['publisher'] ?? '')),
            $metadata['published_date'] ?? '',
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
