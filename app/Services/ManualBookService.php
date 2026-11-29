<?php

namespace App\Services;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Coordina la carga manual, sus posibles duplicados y la limpieza de portadas no utilizadas.
 */
class ManualBookService
{
    /**
     * Recibe los servicios que esta clase necesita mediante inyección de dependencias.
     */
    public function __construct(
        private IsbnService $isbn,
        private GenreService $genres,
        private BookCoverService $covers,
        private ActivityRecorder $activities,
        private BookImportService $catalog
    ) {}

    /**
     * Crea el ejemplar y su actividad; devuelve null si falta confirmar un posible duplicado.
     *
     * @param  array<string, mixed>  $input  Datos previamente validados por el controlador.
     *
     * @throws ValidationException Si el título, estado de lectura o imagen no son válidos.
     */
    public function create(
        User $owner,
        array $input
    ): ?LibraryItem {
        $title = Str::squish($input['title'] ?? '');

        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'El título es obligatorio.',
            ]);
        }

        $readingStatus = $input['reading_status'] ?? null;

        if (! in_array(
            $readingStatus,
            LibraryItem::READING_STATUSES,
            true
        )) {
            throw ValidationException::withMessages([
                'reading_status' => 'Seleccioná Por leer, Leyendo o Leído.',
            ]);
        }

        $isbn = $this->isbn->normalizeManual(
            $input['isbn'] ?? null
        );

        $metadata = [
            'identity_key' => $isbn
                ? 'isbn:'.$isbn
                : 'manual:'.Str::uuid(),

            'google_volume_id' => null,

            'title' => $title,

            'authors' => $this->normalizeAuthors(
                $input['authors'] ?? []
            ),

            'genres' => $this->genres->normalize(
                $input['genres'] ?? []
            ),

            'isbn' => $isbn,

            'publisher' => Str::squish(
                $input['publisher'] ?? ''
            ) ?: null,

            'published_date' => $input['published_date'] ?? null,

            'description' => trim(strip_tags(
                $input['description'] ?? ''
            )) ?: null,

            'thumbnail' => null,

            'source_url' => null,
        ];

        $confirmed = (bool) ($input['confirm_duplicate'] ?? false);
        if ($isbn === null) {
            $metadata['identity_key'] = $this->catalog->manualIdentity($metadata);
        }
        $coverPath = null;

        try {
            if (isset($input['cover'])) {
                $coverPath = $this->covers->store($input['cover']);
                $metadata['thumbnail'] = $coverPath;
            }

            $item = DB::transaction(function () use (
                $owner,
                $metadata,
                $readingStatus,
                $confirmed
            ) {
                User::whereKey($owner->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    ! $confirmed
                    && $this->hasPossibleDuplicate(
                        $owner->id,
                        $metadata
                    )
                ) {
                    return null;
                }

                $book = $this->catalog->findOrCreate($metadata);

                $item = LibraryItem::create([
                    'user_id' => $owner->id,
                    'book_id' => $book->id,
                    'reading_status' => $readingStatus,
                    'availability_status' => 'not_offered',
                ]);

                $this->activities->record(
                    $owner->id,
                    'library.book_added',
                    'Agregaste "'.$book->title
                        .'" manualmente a tu biblioteca.',
                    [
                        'library_item_id' => $item->id,
                        'book_id' => $book->id,
                        'title' => $book->title,
                        'reading_status' => $item->reading_status,
                        'availability_status' => $item->availability_status,
                        'source' => 'manual',
                    ]
                );

                return $item->load([
                    'book',
                    'activeCirculation',
                    'activeReservation',
                ]);
            }, 3);
        } catch (Throwable $exception) {
            $this->covers->delete($coverPath);

            throw $exception;
        }

        if ($item === null || ($coverPath && $item->book->getRawOriginal('thumbnail') !== $coverPath)) {
            $this->covers->delete($coverPath);
        }

        return $item;
    }

    /**
     * Detecta coincidencias de ISBN o de título y autores dentro de la biblioteca del usuario.
     *
     * @param  array<string, mixed>  $metadata  Metadatos bibliográficos normalizados del catálogo.
     */
    private function hasPossibleDuplicate(
        int $userId,
        array $metadata
    ): bool {
        $books = Book::query()
            ->whereIn(
                'id',
                LibraryItem::query()
                    ->select('book_id')
                    ->where('user_id', $userId)
            )
            ->get([
                'id',
                'title',
                'authors',
                'isbn',
            ]);

        $titleKey = Str::lower(
            Str::squish($metadata['title'])
        );

        $authorsKey = $this->authorsKey(
            $metadata['authors']
        );

        foreach ($books as $book) {
            if (
                $metadata['isbn'] !== null
                && $book->isbn === $metadata['isbn']
            ) {
                return true;
            }

            $existingTitleKey = Str::lower(
                Str::squish($book->title)
            );

            if (
                $existingTitleKey === $titleKey
                && $this->authorsKey($book->authors ?? [])
                    === $authorsKey
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normaliza espacios y descarta autores vacíos o repetidos sin distinguir mayúsculas.
     *
     * @param  array<array-key, mixed>  $authors  Autores recibidos del formulario.
     * @return list<string> Autores normalizados y sin duplicados.
     */
    private function normalizeAuthors(array $authors): array
    {
        return collect($authors)
            ->filter(fn ($author) => is_string($author))
            ->map(fn ($author) => Str::squish($author))
            ->filter(fn ($author) => $author !== '')
            ->unique(fn ($author) => Str::lower($author))
            ->values()
            ->all();
    }

    /**
     * Genera una lista normalizada y ordenada para comparar conjuntos de autores.
     *
     * @param  array<array-key, mixed>  $authors  Autores que se desean comparar.
     * @return list<string> Nombres normalizados en orden estable.
     */
    private function authorsKey(array $authors): array
    {
        $normalized = array_map(
            fn ($author) => Str::lower($author),
            $this->normalizeAuthors($authors)
        );

        sort($normalized, SORT_STRING);

        return $normalized;
    }
}
