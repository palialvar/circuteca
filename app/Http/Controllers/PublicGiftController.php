<?php

namespace App\Http\Controllers;

use App\Models\LibraryItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Expone el catálogo público de regalos sin datos privados de contacto.
 */
class PublicGiftController extends Controller
{
    /**
     * Busca y pagina los ejemplares que siguen disponibles para regalo público.
     */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ], [
            'q.string' => 'La búsqueda debe ser un texto.',
            'q.max' => 'La búsqueda no puede superar los 120 caracteres.',
            'page.integer' => 'La página seleccionada no es válida.',
            'page.min' => 'La página seleccionada no es válida.',
            'page.max' => 'La página seleccionada no es válida.',
        ]);

        $term = $input['q'] ?? '';

        $query = LibraryItem::query()
            ->publicGifts()
            ->select('id', 'user_id', 'book_id', 'cover_path', 'custom_title')
            ->withExists('activeReservation')
            ->with([
                'book:id,title,authors,thumbnail',
                'owner:id,name,location',
            ]);

        if ($request->user()) {
            $query->withExists(['activeReservation as requested_by_viewer' => fn (Builder $requests) => $requests
                ->where('requester_id', $request->user()->id)->where('type', 'gift')]);
        }

        if ($term !== '') {
            $pattern = $this->searchPattern($term);

            $query->whereHas('book', function (Builder $books) use ($pattern) {
                $books->where(function (Builder $fields) use ($pattern) {
                    $fields
                        ->whereRaw(
                            "LOWER(title) LIKE LOWER(?) ESCAPE '!'",
                            [$pattern]
                        )
                        ->orWhereRaw(
                            "LOWER(authors) LIKE LOWER(?) ESCAPE '!'",
                            [$pattern]
                        )
                        ->orWhereRaw(
                            "isbn LIKE ? ESCAPE '!'",
                            [$pattern]
                        );
                });
            });
        }

        $results = $query
            ->orderByDesc('id')
            ->paginate(
                20,
                ['*'],
                'page',
                (int) ($input['page'] ?? 1)
            );

        $items = $results->getCollection()->map(
            fn (LibraryItem $item) => $this->publicItem($item)
        );

        return response()->json([
            'items' => $items,
            'page' => $results->currentPage(),
            'last_page' => $results->lastPage(),
            'total' => $results->total(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Devuelve el detalle público de un ejemplar que todavía puede ofrecerse para regalo.
     */
    public function show(Request $request, LibraryItem $libraryItem): JsonResponse
    {
        $query = LibraryItem::query()
            ->publicGifts()
            ->whereKey($libraryItem->id)
            ->select('id', 'user_id', 'book_id', 'cover_path', 'synopsis', 'custom_title', 'custom_language')
            ->withExists('activeReservation')
            ->with([
                'book:id,title,authors,thumbnail,isbn,publisher,published_date,description,language',
                'owner:id,name,location',
            ]);

        if ($request->user()) {
            $query->withExists(['activeReservation as requested_by_viewer' => fn (Builder $requests) => $requests
                ->where('requester_id', $request->user()->id)->where('type', 'gift')]);
        }

        $item = $query->firstOrFail();

        return response()->json([
            'item' => $this->publicItem($item, true),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Construye la representación pública del libro y su propietario sin incluir el email.
     *
     * @return array<string, mixed>
     */
    private function publicItem(
        LibraryItem $item,
        bool $includeDetails = false
    ): array {
        $book = [
            'id' => $item->book->id,
            'title' => $item->effectiveTitle(),
            'authors' => $item->book->authors ?? [],
            'thumbnail' => $item->effectiveThumbnail(),
        ];

        if ($includeDetails) {
            $book = [
                ...$book,
                'isbn' => $item->book->isbn,
                'publisher' => $item->book->publisher,
                'published_date' => $item->book->published_date,
                'language' => $item->effectiveLanguage(),
                'description' => $item->synopsis ?? $item->book->description,
            ];
        }

        return [
            'id' => $item->id,
            'is_reserved' => (bool) $item->active_reservation_exists,
            ...($item->getAttribute('requested_by_viewer') === null ? [] : [
                'requested_by_viewer' => (bool) $item->requested_by_viewer,
            ]),
            'book' => $book,
            'owner' => [
                'id' => $item->owner->id,
                'name' => $item->owner->name,
                'city' => $item->owner->location,
            ],
        ];
    }

    /**
     * Escapa los comodines de LIKE para buscar el término como texto literal.
     */
    private function searchPattern(string $term): string
    {
        $escaped = str_replace(
            ['!', '%', '_'],
            ['!!', '!%', '!_'],
            $term
        );

        return '%'.$escaped.'%';
    }
}
