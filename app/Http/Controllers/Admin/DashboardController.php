<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Expone estadísticas globales para la administración.
 */
class DashboardController extends Controller
{
    /**
     * Devuelve los indicadores de usuarios, colecciones y circulación de la aplicación.
     */
    public function index(Request $request, DashboardService $dashboard): JsonResponse
    {
        $input = $request->validate(['period' => ['sometimes', 'required', Rule::in(['30', '90', 'year'])]],
            ['period.in' => 'Seleccioná un período válido.']);

        return response()->json(['statistics' => $dashboard->statistics(),
            'evolution' => $dashboard->evolution($input['period'] ?? '30')]);
    }
}
