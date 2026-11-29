<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WishlistItem;
use App\Services\ActivityRecorder;
use App\Services\BookImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Gestiona los libros deseados de la cuenta autenticada.
 */
class WishlistController extends Controller
{
    /**
     * Lista la wishlist propia con los metadatos de cada libro.
     */
    public function index(Request $request): JsonResponse
    {
        $items = WishlistItem::with('book')
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->get();

        return response()->json($items);
    }

    /**
     * Resuelve el libro del catálogo y lo agrega a la wishlist sin duplicados.
     */
    public function store(
        Request $request,
        BookImportService $service,
        ActivityRecorder $activities
    ): JsonResponse {
        $input = $request->validate([
            'volume_id' => [
                'required_without:book_id',
                'prohibits:book_id',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'book_id' => ['required_without:volume_id', 'prohibits:volume_id', 'integer', 'min:1', 'exists:books,id'],
        ], [
            'volume_id.required_without' => 'Seleccioná un libro.',
            'volume_id.prohibits' => 'Seleccioná un único libro.',
            'book_id.required_without' => 'Seleccioná un libro.',
            'book_id.prohibits' => 'Seleccioná un único libro.',
            'book_id.exists' => 'El libro seleccionado ya no está disponible.',
            'volume_id.regex' => 'El identificador del libro no es válido.',
        ]);

        $metadata = $service->resolveMetadata($input);
        $userId = $request->user()->id;

        $item = DB::transaction(function () use (
            $service,
            $activities,
            $metadata,
            $userId
        ) {
            // Serializa las incorporaciones a la wishlist de este usuario.
            User::whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            $exists = WishlistItem::where('user_id', $userId)
                ->whereIn('book_id', $service->matchingBookIds($metadata))
                ->exists();

            if ($exists) {
                return null;
            }

            $book = $service->findOrCreate($metadata);

            $item = WishlistItem::create([
                'user_id' => $userId,
                'book_id' => $book->id,
            ])->load('book');

            $activities->record(
                $userId,
                'wishlist.book_added',
                'Agregaste "'.$book->title.'" a tu wishlist.',
                [
                    'wishlist_item_id' => $item->id,
                    'book_id' => $book->id,
                    'title' => $book->title,
                ]
            );

            return $item;
        }, 3);

        if ($item === null) {
            return response()->json([
                'message' => 'Este libro ya está en tu wishlist.',
            ], 409);
        }

        return response()->json($item, 201);
    }

    /**
     * Comprueba la propiedad y elimina la entrada de wishlist registrando la actividad.
     */
    public function destroy(
        Request $request,
        WishlistItem $wishlistItem,
        ActivityRecorder $activities
    ): Response {
        $userId = $request->user()->id;

        abort_unless(
            $wishlistItem->user_id === $userId,
            403,
            'No tenés permiso para quitar este libro.'
        );

        DB::transaction(function () use (
            $wishlistItem,
            $activities,
            $userId
        ) {
            $current = WishlistItem::whereKey($wishlistItem->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            $current->load('book');
            $title = $current->book->title;

            $metadata = [
                'wishlist_item_id' => $current->id,
                'book_id' => $current->book_id,
                'title' => $title,
            ];

            $current->delete();

            $activities->record(
                $userId,
                'wishlist.book_removed',
                'Quitaste "'.$title.'" de tu wishlist.',
                $metadata
            );
        }, 3);

        return response()->noContent();
    }
}
