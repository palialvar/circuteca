<?php

namespace App\Http\Controllers;

use App\Services\ProfileStatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Expone el perfil privado y las estadísticas de la cuenta autenticada.
 */
class ProfileController extends Controller
{
    /**
     * Devuelve los datos propios permitidos y los contadores de actividad del perfil.
     */
    public function show(
        Request $request,
        ProfileStatisticsService $statistics
    ): JsonResponse {
        $user = $request->user();

        $photoUrl = null;

        if ($user->photo_path) {
            $photoUrl = url('/api/profile/photo')
                . '?v='
                . $user->updated_at->getTimestamp();
        }

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'location' => $user->location,
                'joined_at' => $user->created_at->toIso8601String(),
                'photo_url' => $photoUrl,
            ],
            'statistics' => $statistics->forUser($user),
        ]);
    }
}