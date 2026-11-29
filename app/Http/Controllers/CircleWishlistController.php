<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WishlistItem;
use App\Services\CircleAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Expone la wishlist de una persona únicamente a miembros autorizados de su círculo.
 */
class CircleWishlistController extends Controller
{
    /**
     * Autoriza la relación aceptada y pagina los libros de la wishlist seleccionada.
     */
    public function index(
        Request $request,
        User $user,
        CircleAccessService $access
    ): JsonResponse {
        $access->authorize($request->user(), $user);

        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $wishlist = WishlistItem::query()
            ->select('id', 'book_id')
            ->where('user_id', $user->id)
            ->with('book:id,title,authors,thumbnail,source_url')
            ->orderByDesc('id')
            ->paginate(
                20,
                ['*'],
                'page',
                (int) ($input['page'] ?? 1)
            );

        $items = $wishlist->getCollection()->map(
            function (WishlistItem $item): array {
                return [
                    'id' => $item->id,
                    'book' => [
                        'id' => $item->book->id,
                        'title' => $item->book->title,
                        'authors' => $item->book->authors,
                        'thumbnail' => $item->book->thumbnail,
                        'source_url' => $item->book->source_url,
                    ],
                ];
            }
        );

        return response()->json([
            'person' => [
                'id' => $user->id,
                'name' => $user->name,
            ],
            'items' => $items,
            'page' => $wishlist->currentPage(),
            'last_page' => $wishlist->lastPage(),
            'total' => $wishlist->total(),
        ]);
    }
}