<?php

namespace App\Http\Controllers;

use App\Models\BookRequest;
use App\Models\Friendship;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Resume las solicitudes pendientes que requieren atención en el círculo.
 */
class CircleRequestSummaryController extends Controller
{
    /**
     * Devuelve los contadores de solicitudes para el indicador de la navegación.
     */
    public function show(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $hasFriendshipRequests = Friendship::where('status', 'pending')
            ->where('requested_by_id', '!=', $userId)
            ->where(function ($query) use ($userId) {
                $query->where('user_low_id', $userId)
                    ->orWhere('user_high_id', $userId);
            })
            ->exists();

        $hasBookRequests = BookRequest::where('owner_id', $userId)
            ->where('status', 'pending')
            ->exists();

        return response()->json([
            'has_pending_requests' => $hasFriendshipRequests || $hasBookRequests,
        ])->header('Cache-Control', 'private, no-store');
    }
}
