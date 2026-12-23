<?php

namespace App\Services;

use App\Models\Book;
use App\Models\LibraryItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Construye la biblioteca paginada y sus opciones de filtro a partir de los ejemplares propios.
 */
class LibraryQueryService
{
    public const PER_PAGE = 20;

    /**
     * Aplica autor y género, ordena por título y devuelve resultados junto con las opciones de filtro.
     *
     * @param array<string, mixed> $input Datos previamente validados por el controlador.
     * @return array{items: array<int, LibraryItem>, page: int, last_page: int, total: int, per_page: int, filter_options: array{authors: list<string>, genres: list<string>, has_without_genre: bool}}
     */
    public function paginate(int $userId, array $input): array
    {
        $query = $this->libraryQuery($userId)
            ->matchingBook($input['q'] ?? '')
            ->with([
                'book',
                'activeCirculation',
                'activeReservation',
            ]);

        $author = $input['author'] ?? null;
        $genre = $input['genre'] ?? null;
        $withoutGenre = (bool) ($input['without_genre'] ?? false);

        if ($author !== null && $author !== '') {
            $query->whereHas(
                'book',
                function (Builder $books) use ($author): void {
                    $books->whereJsonContains('authors', $author);
                }
            );
        }

        if ($withoutGenre) {
            $query->whereHas(
                'book',
                function (Builder $books): void {
                    $books->where(function (Builder $genres): void {
                        $genres
                            ->whereNull('genres')
                            ->orWhereJsonLength('genres', 0);
                    });
                }
            );
        } elseif ($genre !== null && $genre !== '') {
            $query->whereHas(
                'book',
                function (Builder $books) use ($genre): void {
                    $books->whereJsonContains('genres', $genre);
                }
            );
        }

        $items = $query
            ->orderBy(
                Book::selectRaw('LOWER(title)')
                    ->whereColumn('books.id', 'library_items.book_id')
            )
            ->orderByDesc('library_items.id')
            ->paginate(
                self::PER_PAGE,
                ['*'],
                'page',
                (int) ($input['page'] ?? 1)
            );

        return [
            'items' => $items->items(),
            'page' => $items->currentPage(),
            'last_page' => $items->lastPage(),
            'total' => $items->total(),
            'per_page' => $items->perPage(),
            'filter_options' => $this->filterOptions($userId),
        ];
    }

    /**
     * Construye la consulta base de ejemplares del usuario con libro y estado de lectura válido.
     *
     * @return Builder<LibraryItem> Consulta limitada a los ejemplares del usuario.
     */
    private function libraryQuery(int $userId): Builder
    {
        return LibraryItem::query()
            ->where('user_id', $userId)
            ->whereIn(
                'reading_status',
                LibraryItem::READING_STATUSES
            )
            ->whereHas('book');
    }

    /**
     * Obtiene autores, géneros y presencia de libros sin género en toda la biblioteca propia.
     *
     * @return array{authors: list<string>, genres: list<string>, has_without_genre: bool}
     */
    private function filterOptions(int $userId): array
    {
        $authors = [];
        $genres = [];
        $hasWithoutGenre = false;

        $books = Book::query()
            ->select([
                'id',
                'authors',
                'genres',
            ])
            ->whereIn(
                'id',
                $this->libraryQuery($userId)->select('book_id')
            )
            ->cursor();

        foreach ($books as $book) {
            foreach ($book->authors ?? [] as $author) {
                if (is_string($author) && trim($author) !== '') {
                    $authors[] = $author;
                }
            }

            $bookGenres = $book->genres ?? [];

            if ($bookGenres === []) {
                $hasWithoutGenre = true;
            }

            foreach ($bookGenres as $genre) {
                if (is_string($genre) && trim($genre) !== '') {
                    $genres[] = $genre;
                }
            }
        }

        return [
            'authors' => $this->sortedOptions($authors),
            'genres' => $this->sortedOptions($genres),
            'has_without_genre' => $hasWithoutGenre,
        ];
    }

    /**
     * Elimina opciones repetidas y las ordena de forma natural sin distinguir mayúsculas inicialmente.
     *
     * @param list<string> $values Opciones reunidas desde los libros de la biblioteca.
     * @return list<string> Opciones únicas y ordenadas.
     */
    private function sortedOptions(array $values): array
    {
        $options = array_values(
            array_unique($values, SORT_STRING)
        );

        usort(
            $options,
            fn (string $first, string $second): int => strnatcasecmp($first, $second)
                ?: strcmp($first, $second)
        );

        return $options;
    }
}
