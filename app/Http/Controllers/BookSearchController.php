<?php

namespace App\Http\Controllers;

use App\Services\BookSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Valida las búsquedas bibliográficas y delega su resolución al servicio.
 */
class BookSearchController extends Controller
{
    /**
     * Busca por título o ISBN combinando el catálogo local con Google Books.
     */
    public function search(Request $request, BookSearchService $search): JsonResponse
    {
        $input = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:0', 'max:50'],
        ], [
            'q.required' => 'Ingresá un título o ISBN.',
            'q.string' => 'La búsqueda debe ser texto.',
            'q.min' => 'Ingresá al menos 2 caracteres.',
            'q.max' => 'La búsqueda no puede superar los 200 caracteres.',
            'page.integer' => 'La página debe ser un número entero.',
            'page.min' => 'La página no puede ser negativa.',
            'page.max' => 'Alcanzaste el límite de páginas de esta búsqueda.',
        ]);

        $page = (int) ($input['page'] ?? 0);

        return response()->json($search->search($input['q'], $page));
    }
}
