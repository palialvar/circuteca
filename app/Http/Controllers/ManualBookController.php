<?php

namespace App\Http\Controllers;

use App\Models\LibraryItem;
use App\Services\ManualBookService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Valida los datos bibliográficos y la portada de una carga manual.
 */
class ManualBookController extends Controller
{
    /**
     * Valida el formulario antes de crear el ejemplar o solicitar confirmación de duplicado.
     */
    public function store(
        Request $request,
        ManualBookService $service
    ): JsonResponse {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:500'],

            'authors' => ['nullable', 'array', 'list', 'max:20'],

            'authors.*' => ['string', 'max:100'],

            'genres' => ['nullable', 'array', 'list', 'max:20'],

            'genres.*' => ['string', 'max:120'],

            'isbn' => ['nullable', 'string', 'max:32'],

            'publisher' => ['nullable', 'string', 'max:500'],

            'published_date' => [
                'bail',
                'nullable',
                'string',
                'max:10',
                'regex:/^\d{4}(?:-\d{2}(?:-\d{2})?)?$/',
                function (
                    string $attribute,
                    mixed $value,
                    Closure $fail
                ): void {
                    $parts = explode('-', $value);

                    $year = (int) $parts[0];
                    $month = isset($parts[1])
                        ? (int) $parts[1]
                        : 1;
                    $day = isset($parts[2])
                        ? (int) $parts[2]
                        : 1;

                    if (! checkdate($month, $day, $year)) {
                        $fail(
                            'La fecha de publicación no es válida.'
                        );
                    }
                },
            ],

            'description' => ['nullable', 'string', 'max:20000'],

            'reading_status' => [
                'required',
                'string',
                Rule::in(LibraryItem::READING_STATUSES),
            ],

            'cover' => ['nullable', 'file'],

            'confirm_duplicate' => ['sometimes', 'boolean'],
        ], [
            'title.required' => 'El título es obligatorio.',
            'title.string' => 'El título debe ser texto.',
            'title.max' => 'El título no puede superar los 500 caracteres.',

            'authors.array' => 'Los autores deben enviarse como una lista.',
            'authors.list' => 'La lista de autores no es válida.',
            'authors.max' => 'Podés agregar hasta 20 autores.',
            'authors.*.string' => 'Cada autor debe ser un texto.',
            'authors.*.max' => 'Cada autor puede tener hasta 100 caracteres.',

            'genres.array' => 'Los géneros deben enviarse como una lista.',
            'genres.list' => 'La lista de géneros no es válida.',
            'genres.max' => 'Podés agregar hasta 20 géneros.',
            'genres.*.string' => 'Cada género debe ser un texto.',
            'genres.*.max' => 'Cada género puede tener hasta 120 caracteres.',

            'isbn.string' => 'El ISBN debe ser texto.',
            'isbn.max' => 'El ISBN ingresado es demasiado largo.',

            'publisher.string' => 'La editorial debe ser texto.',
            'publisher.max' => 'La editorial no puede superar los 500 caracteres.',

            'published_date.string' => 'La fecha de publicación debe ser texto.',
            'published_date.max' => 'Usá el formato AAAA, AAAA-MM o AAAA-MM-DD.',
            'published_date.regex' => 'Usá el formato AAAA, AAAA-MM o AAAA-MM-DD.',

            'description.string' => 'La sinopsis debe ser texto.',
            'description.max' => 'La sinopsis no puede superar los 20000 caracteres.',

            'reading_status.required' => 'Seleccioná un estado de lectura.',
            'reading_status.string' => 'El estado de lectura no es válido.',
            'reading_status.in' => 'Seleccioná Por leer, Leyendo o Leído.',

            'cover.file' => 'Seleccioná un archivo de portada válido.',
            'cover.uploaded' => 'No se pudo subir la portada.',

            'confirm_duplicate.boolean' => 'La confirmación del ejemplar no es válida.',
        ]);

        $item = $service->create(
            $request->user(),
            $input
        );

        if ($item === null) {
            $message = 'Encontramos un libro con el mismo ISBN '
                .'o con el mismo título y autores en tu biblioteca. '
                .'¿Querés agregar otro ejemplar?';

            return response()->json([
                'message' => $message,
                'errors' => [
                    'confirm_duplicate' => [$message],
                ],
            ], 409);
        }

        return response()->json($item, 201);
    }
}
