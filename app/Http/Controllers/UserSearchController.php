<?php

namespace App\Http\Controllers;

use App\Models\Friendship;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Permite buscar personas activas sin publicar sus datos privados.
 */
class UserSearchController extends Controller
{
    /**
     * Busca por nombre, excluye al propio usuario e informa el estado de la relación.
     */
    public function search(Request $request): JsonResponse
    {
        $input = $request->validate([
            'q' => ['required_without:user_id', 'nullable', 'string', 'min:2', 'max:100'],
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ], [
            'q.required_without' => 'Ingresá un nombre.',
            'q.string' => 'El nombre debe ser texto.',
            'q.min' => 'Ingresá al menos 2 caracteres.',
            'q.max' => 'La búsqueda no puede superar los 100 caracteres.',
            'page.integer' => 'La página no es válida.',
            'page.min' => 'La página no es válida.',
            'page.max' => 'Alcanzaste el límite de páginas.',
        ]);

        $userId = $request->user()->id;

        $query = User::query()
            ->where('is_active', true)
            ->select('id', 'name', 'photo_path', 'updated_at')
            ->where('id', '!=', $userId);

        if (isset($input['user_id'])) {
            $query->whereKey($input['user_id']);
        } else {
            $query->whereLike('name', '%'.$input['q'].'%');
        }

        $users = $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(
                20,
                ['id', 'name'],
                'page',
                (int) ($input['page'] ?? 1)
            );

        $ids = $users->getCollection()->pluck('id')->all();

        $friendships = Friendship::query()
            ->where(function ($query) use ($userId) {
                $query->where('user_low_id', $userId)
                    ->orWhere('user_high_id', $userId);
            })
            ->where(function ($query) use ($ids) {
                $query->whereIn('user_low_id', $ids)
                    ->orWhereIn('user_high_id', $ids);
            })
            ->get()
            ->keyBy(function (Friendship $friendship) use ($userId) {
                return $friendship->user_low_id === $userId
                    ? $friendship->user_high_id
                    : $friendship->user_low_id;
            });

        $items = $users->getCollection()->map(
            function (User $person) use ($friendships, $userId) {
                $friendship = $friendships->get($person->id);
                $relationship = null;

                if ($friendship) {
                    $relationship = [
                        'id' => $friendship->id,
                        'status' => $friendship->status,
                        'direction' => $friendship->status === 'pending'
                            ? (
                                $friendship->requested_by_id === $userId
                                    ? 'outgoing'
                                    : 'incoming'
                            )
                            : null,
                    ];
                }

                return [
                    'id' => $person->id,
                    'name' => $person->name,
                    'photo_url' => $friendship?->status === 'accepted' && $person->photo_path
                        ? '/api/circle/'.$person->id.'/photo?v='.$person->updated_at->getTimestamp()
                        : null,
                    'friendship' => $relationship,
                ];
            }
        );

        return response()->json([
            'items' => $items,
            'page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
            'total' => $users->total(),
        ]);
    }
}
