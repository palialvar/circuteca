<?php

namespace App\Http\Controllers;

use App\Models\LibraryItem;
use App\Models\User;
use App\Services\CircleAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Expone únicamente datos bibliográficos de ejemplares visibles del círculo. */
class CircleBookController extends Controller
{
    public function show(Request $request, User $user, LibraryItem $libraryItem, CircleAccessService $access): JsonResponse
    {
        $access->authorize($request->user(), $user);
        abort_unless($libraryItem->user_id === $user->id
            && in_array($libraryItem->availability_status, LibraryItem::CIRCLE_VISIBLE_STATUSES, true), 404);

        $libraryItem->load('book:id,google_volume_id,title,authors,isbn,publisher,published_date,language,description,thumbnail');
        abort_unless($libraryItem->book, 404);

        return response()->json([
            'person' => ['id' => $user->id, 'name' => $user->name],
            'item' => [
                'id' => $libraryItem->id,
                'book' => [
                    'id' => $libraryItem->book->id,
                    'title' => $libraryItem->effectiveTitle(),
                    'authors' => $libraryItem->book->authors ?? [],
                    'isbn' => $libraryItem->book->isbn,
                    'publisher' => $libraryItem->book->publisher,
                    'published_date' => $libraryItem->book->published_date,
                    'language' => $libraryItem->effectiveLanguage(),
                    'description' => $libraryItem->synopsis ?? $libraryItem->book->description,
                    'thumbnail' => $libraryItem->effectiveThumbnail(),
                ],
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
