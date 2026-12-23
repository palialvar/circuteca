<?php

namespace App\Http\Controllers;

use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\LibraryItem;
use App\Models\User;
use App\Services\ActivityRecorder;
use App\Services\BookImportService;
use App\Services\LibraryQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Gestiona los ejemplares propios y sus estados de lectura, puntaje y disponibilidad.
 */
class LibraryController extends Controller
{
    /**
     * Valida filtros y página, y devuelve la biblioteca propia ordenada por título.
     */
    public function index(
        Request $request,
        LibraryQueryService $service
    ): JsonResponse {
        $input = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:1000000',
            ],

            'author' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'genre' => [
                'nullable',
                'string',
                'max:1000',
                Rule::prohibitedIf(
                    fn () => $request->boolean('without_genre')
                ),
            ],

            'without_genre' => [
                'sometimes',
                'boolean',
            ],
        ], [
            'q.string' => 'La búsqueda debe ser un texto.',
            'q.max' => 'La búsqueda no puede superar los 120 caracteres.',
            'page.integer' => 'La página debe ser un número entero.',
            'page.min' => 'La página debe ser mayor o igual a 1.',
            'page.max' => 'La página solicitada supera el límite permitido.',

            'author.string' => 'El autor seleccionado no es válido.',
            'author.max' => 'El nombre del autor es demasiado largo.',

            'genre.string' => 'El género seleccionado no es válido.',
            'genre.max' => 'El nombre del género es demasiado largo.',
            'genre.prohibited' => 'Seleccioná un género o Sin género, pero no ambas opciones.',

            'without_genre.boolean' => 'El filtro Sin género no es válido.',
        ]);

        return response()->json(
            $service->paginate(
                $request->user()->id,
                $input
            )
        );
    }

    /**
     * Comprueba la propiedad y devuelve el detalle del ejemplar con su circulación actual.
     */
    public function show(
        Request $request,
        LibraryItem $libraryItem
    ): JsonResponse {
        abort_unless(
            $libraryItem->user_id === $request->user()->id,
            403,
            'Solo podés consultar el detalle privado de tus propios ejemplares.'
        );

        return response()->json(
            $libraryItem->load([
                'book',
                'activeCirculation',
                'activeReservation',
            ])
        );
    }

    /**
     * Agrega un ejemplar desde el catálogo, pidiendo confirmación ante un posible duplicado.
     */
    public function store(
        Request $request,
        BookImportService $service,
        ActivityRecorder $activities
    ): JsonResponse {
        $input = $request->validate([
            'volume_id' => [
                'required_without:book_id',
                'prohibits:book_id',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'book_id' => ['required_without:volume_id', 'prohibits:volume_id', 'integer', 'min:1', 'exists:books,id'],
            'reading_status' => [
                'required',
                Rule::in(LibraryItem::READING_STATUSES),
            ],
            'confirm_duplicate' => [
                'sometimes',
                'boolean',
            ],
        ], [
            'volume_id.required_without' => 'Seleccioná un libro.',
            'volume_id.prohibits' => 'Seleccioná un único libro.',
            'book_id.required_without' => 'Seleccioná un libro.',
            'book_id.prohibits' => 'Seleccioná un único libro.',
            'book_id.exists' => 'El libro seleccionado ya no está disponible.',
            'volume_id.regex' => 'El identificador del libro no es válido.',
            'reading_status.required' => 'Seleccioná un estado inicial.',
            'reading_status.in' => 'El estado debe ser Por leer, Leyendo o Leído.',
            'confirm_duplicate.boolean' => 'La confirmación no es válida.',
        ]);

        $metadata = $service->resolveMetadata($input);
        $confirmed = $request->boolean('confirm_duplicate');
        $userId = $request->user()->id;

        $item = DB::transaction(function () use (
            $service,
            $activities,
            $metadata,
            $input,
            $confirmed,
            $userId
        ) {
            User::whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            $exists = LibraryItem::where('user_id', $userId)
                ->whereIn('book_id', $service->matchingBookIds($metadata))
                ->exists();

            if ($exists && ! $confirmed) {
                return null;
            }

            $book = $service->createForLibrary($metadata);

            $item = LibraryItem::create([
                'user_id' => $userId,
                'book_id' => $book->id,
                'reading_status' => $input['reading_status'],
                'availability_status' => 'not_offered',
            ])->load([
                'book',
                'activeCirculation',
                'activeReservation',
            ]);

            $activities->record(
                $userId,
                'library.book_added',
                'Agregaste "'.$book->title.'" a tu biblioteca.',
                [
                    'library_item_id' => $item->id,
                    'book_id' => $book->id,
                    'title' => $book->title,
                    'reading_status' => $item->reading_status,
                    'availability_status' => $item->availability_status,
                ]
            );

            return $item;
        }, 3);

        if ($item === null) {
            $message = 'Este libro ya está en tu biblioteca. '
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

    /**
     * Actualiza campos permitidos sin alterar ejemplares ajenos ni estados bloqueados por circulación.
     */
    public function update(
        Request $request,
        LibraryItem $libraryItem,
        ActivityRecorder $activities
    ): JsonResponse {
        $userId = $request->user()->id;

        abort_unless(
            $libraryItem->user_id === $userId,
            403,
            'No tenés permiso para modificar este libro.'
        );

        // Mantiene compatibles clientes anteriores sin volver a guardar el estado retirado.
        if ($request->input('availability_status') === 'available_for_gift') {
            $request->merge(['availability_status' => 'available_for_loan_and_gift']);
        }

        $input = $request->validate([
            'reading_status' => [
                Rule::requiredIf(fn () => ! $request->hasAny(['availability_status', 'rating'])),
                Rule::in(LibraryItem::READING_STATUSES),
            ],
            'availability_status' => [
                Rule::requiredIf(fn () => ! $request->hasAny(['reading_status', 'rating'])),
                Rule::in(LibraryItem::MANUAL_AVAILABILITY_STATUSES),
            ],
            'rating' => [
                'sometimes',
                'nullable',
                'numeric',
                'between:0,5',
                'multiple_of:0.5',
            ],
        ], [
            'reading_status.required' => 'Seleccioná un estado.',
            'reading_status.in' => 'El estado de lectura no es válido.',
            'availability_status.required' => 'Seleccioná un estado.',
            'availability_status.in' => 'La disponibilidad seleccionada no es válida. Para prestar o entregar, registrá un movimiento.',
            'rating.numeric' => 'El puntaje debe ser un número.',
            'rating.between' => 'El puntaje debe estar entre 0 y 5.',
            'rating.multiple_of' => 'El puntaje debe avanzar en intervalos de 0,5.',
        ]);

        $item = DB::transaction(function () use (
            $libraryItem,
            $activities,
            $input,
            $userId
        ) {
            $current = LibraryItem::whereKey($libraryItem->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('availability_status', $input)) {
                $hasActiveMovement = $current->circulations()
                    ->whereIn(
                        'status',
                        Circulation::ACTIVE_STATUSES
                    )
                    ->exists();

                $hasActiveReservation = $current
                    ->activeReservation()
                    ->exists();

                $hasManagedAvailability = ! in_array(
                    $current->availability_status,
                    LibraryItem::MANUAL_AVAILABILITY_STATUSES,
                    true
                );

                abort_if(
                    $hasActiveMovement
                        || $hasActiveReservation
                        || $hasManagedAvailability,
                    409,
                    'La disponibilidad de este ejemplar se gestiona desde su registro de circulacion o reserva.'
                );

                $changesAvailability =
                    $input['availability_status']
                    !== $current->availability_status;

                $keepsGiftAvailable = in_array(
                    $input['availability_status'],
                    LibraryItem::GIFT_AVAILABILITY_STATUSES,
                    true
                );

                abort_if(
                    $changesAvailability
                        && ! $keepsGiftAvailable
                        && $this->hasPendingGiftRequests($current),
                    409,
                    'Este ejemplar tiene solicitudes de regalo pendientes. Gestionalas en Mi círculo antes de retirar la publicación.'
                );
            }

            $before = $current->only(
                'reading_status',
                'availability_status',
                'rating'
            );

            $current->fill($input);

            if ($current->isDirty()) {
                if ($current->isDirty('availability_status')) {
                    $this->closeUnavailableRequests($current);
                }

                $current->save();
                $current->load('book');

                $title = $current->book->title;

                $activities->record(
                    $userId,
                    'library.book_updated',
                    array_keys($input) === ['rating']
                        ? 'Actualizaste el puntaje de "'.$title.'".'
                        : 'Actualizaste el estado de "'.$title.'".',
                    [
                        'library_item_id' => $current->id,
                        'book_id' => $current->book_id,
                        'title' => $title,
                        'before' => $before,
                        'after' => $current->only(
                            'reading_status',
                            'availability_status',
                            'rating'
                        ),
                    ]
                );
            }

            return $current->load([
                'book',
                'activeCirculation',
                'activeReservation',
            ]);
        }, 3);

        return response()->json($item);
    }

    /**
     * Elimina el ejemplar propio permitido y registra la actividad dentro de una transacción.
     */
    public function destroy(
        Request $request,
        LibraryItem $libraryItem,
        ActivityRecorder $activities,
        \App\Services\BookCoverService $covers
    ): Response {
        $userId = $request->user()->id;

        abort_unless(
            $libraryItem->user_id === $userId,
            403,
            'No tenés permiso para quitar este libro.'
        );

        $coverPath = DB::transaction(function () use (
            $libraryItem,
            $activities,
            $userId
        ) {
            $current = LibraryItem::whereKey($libraryItem->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            $hasActiveMovement = $current->circulations()
                ->whereIn(
                    'status',
                    Circulation::ACTIVE_STATUSES
                )
                ->exists();

            $hasActiveReservation = $current
                ->activeReservation()
                ->exists();

            abort_if(
                $hasActiveMovement
                    || $hasActiveReservation
                    || in_array(
                        $current->availability_status,
                        ['loaned', 'gift_pending', 'reserved'],
                        true
                    ),
                409,
                'No podés quitar un ejemplar con un préstamo, una reserva o una entrega pendiente.'
            );

            abort_if(
                $this->hasPendingGiftRequests($current),
                409,
                'Este ejemplar tiene solicitudes de regalo pendientes. Gestionalas en Mi círculo antes de quitarlo.'
            );

            $current->load('book');
            $title = $current->book->title;

            $metadata = [
                'library_item_id' => $current->id,
                'book_id' => $current->book_id,
                'title' => $title,
                'reading_status' => $current->reading_status,
                'availability_status' => $current->availability_status,
            ];

            $current->delete();

            $activities->record(
                $userId,
                'library.book_removed',
                'Quitaste "'.$title.'" de tu biblioteca.',
                $metadata
            );
            return $current->cover_path;
        }, 3);

        $covers->delete($coverPath);

        return response()->noContent();
    }

    /**
     * Indica si el ejemplar tiene solicitudes de regalo pendientes de respuesta.
     */
    private function hasPendingGiftRequests(
        LibraryItem $item
    ): bool {
        return BookRequest::where('library_item_id', $item->id)
            ->where('type', 'gift')
            ->where('status', 'pending')
            ->exists();
    }

    /**
     * Cierra las solicitudes pendientes cuyo tipo ya no admite la disponibilidad del ejemplar.
     */
    private function closeUnavailableRequests(
        LibraryItem $item
    ): void {
        $unavailableTypes = [];

        if (! in_array(
            $item->availability_status,
            LibraryItem::LOAN_AVAILABILITY_STATUSES,
            true
        )) {
            $unavailableTypes[] = 'loan';
        }

        if (! in_array(
            $item->availability_status,
            LibraryItem::GIFT_AVAILABILITY_STATUSES,
            true
        )) {
            $unavailableTypes[] = 'gift';
        }

        if ($unavailableTypes === []) {
            return;
        }

        BookRequest::where('library_item_id', $item->id)
            ->where('status', 'pending')
            ->whereIn('type', $unavailableTypes)
            ->update([
                'status' => 'unavailable',
                'closed_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
