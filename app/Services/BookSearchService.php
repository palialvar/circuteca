<?php

namespace App\Services;

use App\Models\Book;
use App\Support\BookTitle;
use App\Support\BookDescription;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Combina resultados del catálogo compartido con ediciones todavía no guardadas de Google Books.
 */
class BookSearchService
{
    /**
     * Recibe los servicios que esta clase necesita mediante inyección de dependencias.
     */
    public function __construct(private GoogleBooksService $google, private BookImportService $catalog) {}

    /**
     * Busca sin duplicar ediciones y conserva los resultados locales si Google Books no está disponible.
     *
     * @return array{items: list<array<string, mixed>>, page: int, has_more: bool, warning: string} Resultados y estado de paginación.
     * @throws HttpException Si el proveedor falla y no hay resultados locales utilizables.
     */
    public function search(string $query, int $page): array
    {
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query).'%';
        $compact = strtoupper(preg_replace('/[\s-]+/', '', $query));
        $local = Book::whereIn('id', Book::selectRaw('MIN(id)')->groupBy('identity_key'))
            ->where(function ($fields) use ($pattern, $compact) {
                $fields->whereRaw("LOWER(title) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(authors) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
                if ($compact !== '') {
                    $fields->orWhereRaw("UPPER(REPLACE(REPLACE(isbn, '-', ''), ' ', '')) = ?", [$compact]);
                    if (preg_match('/^\d{9}[\dX]$/', $compact)) {
                        $isbn = app(IsbnService::class)->normalize([
                            ['type' => 'ISBN_10', 'identifier' => $compact],
                        ]);
                        $fields->orWhere('isbn', $isbn);
                    }
                }
            })->orderByRaw('LOWER(title)')->orderBy('id')->skip($page * 20)->take(21)->get();

        $hasMoreLocal = $local->count() > 20;
        $items = $local->take(20)->unique(fn (Book $book) => $this->catalog->localMetadata($book)['identity_key'])
            ->map(fn (Book $book) => $this->localResult($book))->values()->all();
        $warning = '';
        $hasMoreGoogle = false;

        try {
            $response = $this->google->search($query, $page);
            $volumes = $response['items'] ?? [];
            $hasMoreGoogle = count($volumes) === 20;
            $seen = [];
            foreach ($volumes as $volume) {
                if (empty($volume['id']) || empty($volume['volumeInfo']['title'])) {
                    continue;
                }
                $metadata = $this->catalog->metadataFromVolume($volume, $volume['id']);
                // Las ediciones ya guardadas se muestran desde el catálogo local.
                if ($this->catalog->findExisting($metadata)) {
                    continue;
                }
                if (isset($seen[$metadata['identity_key']]) || isset($seen['google:'.$volume['id']])) {
                    continue;
                }
                $seen[$metadata['identity_key']] = true;
                $seen['google:'.$volume['id']] = true;
                $items[] = [
                    'book_id' => null,
                    ...$this->publicMetadata($metadata),
                ];
            }
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 503 || ! $items) {
                throw $exception;
            }
            $warning = 'Mostramos los libros guardados en Circuteca. No pudimos ampliar la búsqueda en Google Books.';
        }

        return [
            'items' => array_values($items),
            'page' => $page,
            'has_more' => $hasMoreLocal || $hasMoreGoogle,
            'warning' => $warning,
        ];
    }

    /**
     * Prepara un resultado local con su identificador y la URL visible de la portada.
     *
     * @return array<string, mixed>
     */
    private function localResult(Book $book): array
    {
        return [
            'book_id' => $book->id,
            ...$this->publicMetadata($this->catalog->localMetadata($book)),
            'thumbnail' => $book->thumbnail,
        ];
    }

    /**
     * Selecciona los metadatos bibliográficos visibles y elimina las etiquetas HTML de la descripción.
     *
     * @param array<string, mixed> $metadata Metadatos bibliográficos normalizados del catálogo.
     * @return array<string, mixed>
     */
    private function publicMetadata(array $metadata): array
    {
        return [
            'google_volume_id' => $metadata['google_volume_id'] ?? null,
            'title' => ! empty($metadata['google_volume_id'])
                ? BookTitle::sentenceCase($metadata['title'])
                : $metadata['title'],
            'authors' => $metadata['authors'] ?? [],
            'isbn' => $metadata['isbn'] ?? null,
            'publisher' => $metadata['publisher'] ?? null,
            'published_date' => $metadata['published_date'] ?? null,
            'language' => $metadata['language'] ?? null,
            'description' => BookDescription::plainText($metadata['description'] ?? ''),
            'thumbnail' => $metadata['thumbnail'] ?? null,
            'source_url' => $metadata['source_url'] ?? null,
        ];
    }
}
