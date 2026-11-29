<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Expone el historial privado de actividad del usuario autenticado.
 */
class ActivityController extends Controller
{
    /**
     * Devuelve las actividades propias, paginadas de la más reciente a la más antigua.
     */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $activities = $request->user()
            ->activities()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(
                10,
                ['id', 'type', 'description', 'created_at'],
                'page',
                (int) ($input['page'] ?? 1)
            );

        $items = $activities->getCollection()->map(
            function (Activity $activity): array {
                return [
                    'id' => $activity->id,
                    'type' => $activity->type,
                    'description' => $activity->description,
                    'created_at' => $activity->created_at->toIso8601String(),
                ];
            }
        );

        return response()->json([
            'items' => $items,
            'page' => $activities->currentPage(),
            'last_page' => $activities->lastPage(),
            'total' => $activities->total(),
        ]);
    }
}
