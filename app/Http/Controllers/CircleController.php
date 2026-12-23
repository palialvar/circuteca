<?php

namespace App\Http\Controllers;

use App\Models\BookRequest;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use App\Services\CircleAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Expone los miembros activos del círculo y sus ejemplares disponibles.
 */
class CircleController extends Controller
{
    /**
     * Pagina las relaciones aceptadas entre cuentas activas sin exponer correos.
     */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $userId = $request->user()->id;

        $friendships = Friendship::with([
            'lowUser:id,name,photo_path,updated_at',
            'highUser:id,name,photo_path,updated_at',
        ])
            ->where('status', 'accepted')
            ->whereHas('lowUser', fn ($query) => $query->where('is_active', true))
            ->whereHas('highUser', fn ($query) => $query->where('is_active', true))
            ->where(function ($query) use ($userId) {
                $query->where('user_low_id', $userId)
                    ->orWhere('user_high_id', $userId);
            })
            ->orderByDesc('id')
            ->paginate(
                20,
                ['*'],
                'page',
                (int) ($input['page'] ?? 1)
            );

        $items = $friendships->getCollection()->map(
            function (Friendship $friendship) use ($userId) {
                $person = $friendship->user_low_id === $userId
                    ? $friendship->highUser
                    : $friendship->lowUser;

                return [
                    'id' => $person->id,
                    'name' => $person->name,
                    'photo_url' => $person->photo_path
                        ? '/api/circle/'.$person->id.'/photo?v='.$person->updated_at->getTimestamp()
                        : null,
                ];
            }
        );

        return response()->json([
            'items' => $items,
            'page' => $friendships->currentPage(),
            'last_page' => $friendships->lastPage(),
            'total' => $friendships->total(),
        ]);
    }

    /**
     * Lista los ejemplares visibles del círculo, excluyendo siempre los privados.
     */
    public function books(
        Request $request,
        User $user,
        CircleAccessService $access
    ): JsonResponse {
        $viewerId = $request->user()->id;
        $access->authorize($request->user(), $user);

        $input = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'availability' => [
                'sometimes',
                Rule::in([
                    'all',
                    'available_for_loan',
                    'available_for_gift',
                    'available_for_loan_and_gift',
                ]),
            ],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ], [
            'availability.in' =>
                'El filtro seleccionado no es válido.',
            'q.string' => 'La búsqueda debe ser un texto.',
            'q.max' => 'La búsqueda no puede superar los 120 caracteres.',
        ]);

        $availability = $input['availability'] ?? 'all';

        $allowedStatuses = match ($availability) {
            'available_for_loan' =>
                LibraryItem::LOAN_AVAILABILITY_STATUSES,

            'available_for_gift' =>
                LibraryItem::GIFT_AVAILABILITY_STATUSES,

            'available_for_loan_and_gift' => ['available_for_loan_and_gift', 'available_for_gift'],

            default => LibraryItem::CIRCLE_VISIBLE_STATUSES,
        };

        $books = LibraryItem::query()
            ->matchingBook($input['q'] ?? '')
            ->select('id', 'book_id', 'availability_status', 'cover_path', 'custom_title')
            ->with('book:id,title,authors,thumbnail')
            ->with('activeCirculation:id,library_item_id,status')
            ->withExists('activeReservation')
            ->where('user_id', $user->id)
            ->whereIn('availability_status', $allowedStatuses)
            ->whereHas('book')
            ->when($availability !== 'all', fn ($query) => $query
                ->whereDoesntHave('activeCirculation')
                ->whereDoesntHave('activeReservation'))
            ->orderByDesc('id')
            ->paginate(
                20,
                ['*'],
                'page',
                (int) ($input['page'] ?? 1)
            );

        $requests = BookRequest::where('requester_id', $viewerId)
            ->whereIn(
                'library_item_id',
                $books->getCollection()->pluck('id')
            )
            ->whereIn('status', ['pending', 'reserved'])
            ->get()
            ->keyBy('library_item_id');

        $items = $books->getCollection()->map(
            function (LibraryItem $item) use ($requests) {
                $status = $item->activeCirculation
                    ? ($item->activeCirculation->status === 'loaned' ? 'loaned' : 'gift_pending')
                    : ($item->active_reservation_exists ? 'reserved' : $item->availability_status);
                return [
                    'id' => $item->id,
                    'request_status' =>
                        $requests->get($item->id)?->status,
                    'availability_status' =>
                        $status,
                    'book' => [
                        'id' => $item->book->id,
                        'title' => $item->effectiveTitle(),
                        'authors' => $item->book->authors,
                        'thumbnail' => $item->effectiveThumbnail(),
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
            'page' => $books->currentPage(),
            'last_page' => $books->lastPage(),
            'total' => $books->total(),
        ]);
    }
}
