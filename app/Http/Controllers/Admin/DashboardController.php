<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\DashboardService;
use Illuminate\Http\JsonResponse;

/**
 * Expone estadísticas globales para la administración.
 */
class DashboardController extends Controller
{
    /**
     * Devuelve los indicadores de usuarios, colecciones y circulación de la aplicación.
     */
    public function index(DashboardService $dashboard): JsonResponse
    {
        return response()->json(['statistics' => $dashboard->statistics()]);
    }
}
