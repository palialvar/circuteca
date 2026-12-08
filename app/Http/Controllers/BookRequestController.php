<?php

namespace App\Http\Controllers;

use App\Models\BookRequest;
use App\Models\LibraryItem;
use App\Services\BookRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Expone las solicitudes de préstamo o regalo y la entrega de reservas.
 */
class BookRequestController extends Controller
{
    /**
     * Lista las solicitudes recibidas o enviadas por el usuario autenticado.
     */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'direction' => ['sometimes', Rule::in(['incoming', 'outgoing'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);
        $incoming = ($input['direction'] ?? 'incoming') === 'incoming';
        $requests = BookRequest::with(['requester:id,name,email', 'owner:id,name', 'libraryItem:id,book_id,cover_path,custom_title', 'libraryItem.book:id,title,thumbnail'])
            ->where($incoming ? 'owner_id' : 'requester_id', $request->user()->id)
            ->orderByRaw("CASE status WHEN 'reserved' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END")
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(20, ['*'], 'page', (int) ($input['page'] ?? 1));

        return response()->json([
            'items' => collect($requests->items())->map(function (BookRequest $entry) use ($request, $incoming) {
                $contact = $this->reservationContact($entry, $request->user()->id);

                return [
                    'id' => $entry->id, 'type' => $entry->type, 'status' => $entry->status,
                    'library_item_id' => $entry->library_item_id,
                    'title' => $entry->libraryItem->effectiveTitle(),
                    'thumbnail' => $entry->libraryItem->effectiveThumbnail(),
                    'person' => $incoming ? $entry->requester->only('id', 'name') : $entry->owner->only('id', 'name'),
                    'reserved_at' => $entry->reservationDate(),
                    'updated_at' => $entry->updated_at->toISOString(),
                    ...($contact === null ? [] : ['reservation_contact' => $contact]),
                ];
            }),
            'page' => $requests->currentPage(), 'last_page' => $requests->lastPage(), 'total' => $requests->total(),
            'timezone' => config('circulation.timezone'),
        ]);
    }

    /**
     * Valida el tipo de solicitud y solicita un ejemplar disponible.
     */
    public function store(Request $request, LibraryItem $libraryItem, BookRequestService $service): JsonResponse
    {
        $input = $request->validate(['type' => ['required', Rule::in(['loan', 'gift'])]]);
        $entry = $service->create($request->user(), $libraryItem, $input['type']);

        return response()->json(['message' => $entry->type === 'gift'
            ? 'Enviaste la solicitud. El ejemplar quedó reservado mientras el propietario la revisa y se coordina la entrega.'
            : 'Enviaste la solicitud. La persona la verá en Tu Círculo.',
            'request' => $entry->only('id', 'status', 'type')], 201);
    }

    /**
     * Acepta, rechaza o cancela una solicitud según los permisos de quien responde.
     */
    public function update(Request $request, BookRequest $bookRequest, BookRequestService $service): JsonResponse
    {
        abort_unless(in_array($request->user()->id, [$bookRequest->owner_id, $bookRequest->requester_id], true), 403);
        $input = $request->validate(['action' => ['required', Rule::in(['accept', 'reject', 'cancel'])]]);
        $entry = $service->respond($request->user(), $bookRequest, $input['action']);

        $contact = $this->reservationContact($entry, $request->user()->id);
        $message = match ($entry->status) {
            'reserved' => 'Aceptaste la solicitud. El ejemplar quedó reservado hasta la entrega.',
            'rejected' => 'Rechazaste la solicitud.',
            default => 'Cancelaste la solicitud o reserva.',
        };

        if ($contact !== null) {
            $message .= ' Correo de '.$contact['name'].': '.$contact['email']
                . '. Contactalo para coordinar la entrega.';
        }

        return response()->json([
            'message' => $message,
            'request' => [
                ...$entry->only('id', 'status', 'type'),
                ...($contact === null ? [] : ['reservation_contact' => $contact]),
            ],
        ]);
    }

    /**
     * Registra la entrega física de un ejemplar previamente reservado.
     */
    public function deliver(Request $request, BookRequest $bookRequest, BookRequestService $service): JsonResponse
    {
        abort_unless($bookRequest->owner_id === $request->user()->id, 403);
        $input = $request->validate([
            'started_on' => ['required', 'date_format:Y-m-d',
                'before_or_equal:'.now(config('circulation.timezone'))->toDateString()],
        ], ['started_on.required' => 'Indicá la fecha de entrega.',
            'started_on.date_format' => 'Ingresá una fecha de entrega válida con formato AAAA-MM-DD.',
            'started_on.before_or_equal' => 'La fecha no puede ser futura.']);
        $movement = $service->deliver($request->user(), $bookRequest, $input['started_on']);

        return response()->json(['message' => 'Registraste la entrega del ejemplar.', 'movement' => $movement]);
    }

    /**
     * Devuelve el contacto solo al propietario de un regalo reservado; en los demás casos, null.
     *
     * @return array{name: string, email: string}|null Contacto autorizado del solicitante.
     */
    private function reservationContact(BookRequest $entry, int $viewerId): ?array
    {
        if ($entry->owner_id !== $viewerId || $entry->type !== 'gift' || $entry->status !== 'reserved') {
            return null;
        }

        $entry->loadMissing('requester:id,name,email');

        return $entry->requester->only('name', 'email');
    }
}
