<?php

namespace App\Http\Controllers;

use App\Models\Circulation;
use App\Models\LibraryItem;
use App\Services\CompleteCirculationService;
use App\Services\StartCirculationService;
use App\Services\UpdateCirculationRecipientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Valida y coordina los movimientos de los ejemplares propios.
 */
class CirculationController extends Controller
{
    /**
     * Verifica la propiedad del ejemplar y pagina su historial de circulación.
     */
    public function index(
        Request $request,
        LibraryItem $libraryItem
    ): JsonResponse {
        $userId = $request->user()->id;

        abort_unless(
            $libraryItem->user_id === $userId,
            403,
            'Solo podés consultar el historial de tus propios ejemplares.'
        );

        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $movements = $libraryItem->circulations()
            ->where('user_id', $userId)
            ->orderByDesc('started_on')
            ->orderByDesc('id')
            ->paginate(
                20,
                [
                    'id',
                    'type',
                    'status',
                    'recipient_user_id',
                    'recipient_name',
                    'book_title',
                    'started_on',
                    'completed_on',
                ],
                'page',
                (int) ($input['page'] ?? 1)
            );

        return response()->json([
            'items' => $movements->items(),
            'page' => $movements->currentPage(),
            'last_page' => $movements->lastPage(),
            'total' => $movements->total(),
        ]);
    }

    /**
     * Valida destinatario, tipo y fecha antes de iniciar un préstamo o regalo.
     */
    public function store(
        Request $request,
        LibraryItem $libraryItem,
        StartCirculationService $starter
    ): JsonResponse {
        $owner = $request->user();

        abort_unless(
            $libraryItem->user_id === $owner->id,
            403,
            'Solo podés registrar movimientos de tus propios ejemplares.'
        );

        $input = $request->validate([
            'type' => [
                'required',
                Rule::in(Circulation::TYPES),
            ],
            'recipient_type' => [
                'required',
                Rule::in(['circle', 'external']),
            ],
            'recipient_user_id' => [
                'required_if:recipient_type,circle',
                'prohibited_unless:recipient_type,circle',
                'nullable',
                'integer',
                Rule::notIn([$owner->id]),
                'exists:users,id',
            ],
            'recipient_name' => [
                'required_if:recipient_type,external',
                'prohibited_unless:recipient_type,external',
                'nullable',
                'string',
                'max:100',
            ],
            'started_on' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],
            'previous_availability' => [
                'sometimes',
                'nullable',
                Rule::in(LibraryItem::MANUAL_AVAILABILITY_STATUSES),
            ],
        ], [
            'type.required' => 'Seleccioná préstamo o regalo.',
            'type.in' => 'El tipo de movimiento no es válido.',
            'recipient_type.required' => 'Seleccioná el tipo de destinatario.',
            'recipient_type.in' => 'El tipo de destinatario no es válido.',
            'recipient_user_id.required_if' => 'Seleccioná una persona de tu círculo.',
            'recipient_user_id.prohibited_unless' => 'Para una persona externa, ingresá solamente su nombre.',
            'recipient_user_id.integer' => 'La persona seleccionada no es válida.',
            'recipient_user_id.not_in' => 'No podés seleccionarte como destinatario.',
            'recipient_user_id.exists' => 'La persona seleccionada ya no está disponible.',
            'recipient_name.required_if' => 'Ingresá el nombre de la persona.',
            'recipient_name.prohibited_unless' => 'Para una persona del círculo, seleccioná su usuario.',
            'recipient_name.string' => 'El nombre debe ser texto.',
            'recipient_name.max' => 'El nombre no puede superar los 100 caracteres.',
            'started_on.required' => 'Ingresá la fecha del movimiento.',
            'started_on.date_format' => 'La fecha debe tener formato AAAA-MM-DD.',
            'started_on.before_or_equal' => 'La fecha no puede ser futura.',
            'previous_availability.in' => 'La disponibilidad anterior no es válida.',
        ]);

        $movement = $starter->start($owner, $libraryItem, $input);

        return response()->json([
            'message' => $movement->type === 'loan'
                ? 'Registraste el préstamo.'
                : 'Registraste el regalo pendiente de entrega.',
            'movement' => $movement,
        ], 201);
    }

    /** Valida y actualiza únicamente el destinatario de un préstamo propio activo. */
    public function updateRecipient(Request $request, Circulation $circulation, UpdateCirculationRecipientService $updater): JsonResponse
    {
        $owner = $request->user();
        abort_unless($circulation->user_id === $owner->id, 403, 'Solo podés editar tus propios préstamos.');
        $input = $request->validate([
            'recipient_type' => [
                'required',
                Rule::in(['circle', 'external']),
            ],
            'recipient_user_id' => [
                'required_if:recipient_type,circle',
                'prohibited_unless:recipient_type,circle',
                'nullable',
                'integer',
                Rule::notIn([$owner->id]),
                'exists:users,id',
            ],
            'recipient_name' => [
                'required_if:recipient_type,external',
                'prohibited_unless:recipient_type,external',
                'nullable',
                'string',
                'max:100',
            ],
        ], [
            'recipient_type.required' => 'Seleccioná el tipo de destinatario.',
            'recipient_type.in' => 'El tipo de destinatario no es válido.',
            'recipient_user_id.required_if' => 'Seleccioná una persona de tu círculo.',
            'recipient_user_id.prohibited_unless' => 'Para una persona externa, ingresá solamente su nombre.',
            'recipient_user_id.integer' => 'La persona seleccionada no es válida.',
            'recipient_user_id.not_in' => 'No podés seleccionarte como destinatario.',
            'recipient_user_id.exists' => 'La persona seleccionada ya no está disponible.',
            'recipient_name.required_if' => 'Ingresá el nombre de la persona.',
            'recipient_name.prohibited_unless' => 'Para una persona del círculo, seleccioná su usuario.',
            'recipient_name.string' => 'El nombre debe ser texto.',
            'recipient_name.max' => 'El nombre no puede superar los 100 caracteres.',
        ]);
        return response()->json([
            'message' => 'Actualizaste el destinatario del préstamo.',
            'movement' => $updater->update($owner, $circulation, $input),
        ]);
    }

    /**
     * Valida la fecha y registra la devolución de un préstamo o entrega de un regalo.
     */
    public function complete(
        Request $request,
        Circulation $circulation,
        CompleteCirculationService $completer
    ): JsonResponse {
        $owner = $request->user();

        abort_unless(
            $circulation->user_id === $owner->id,
            403,
            'Solo podés actualizar tus propios movimientos.'
        );

        $input = $request->validate([
            'completed_on' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],
        ], [
            'completed_on.required' => 'Ingresá la fecha de devolución o entrega.',
            'completed_on.date_format' => 'La fecha debe tener formato AAAA-MM-DD.',
            'completed_on.before_or_equal' => 'La fecha no puede ser futura.',
        ]);

        $movement = $completer->complete(
            $owner,
            $circulation,
            $input['completed_on']
        );

        return response()->json([
            'message' => $movement->type === 'loan'
                ? 'Registraste la devolución del préstamo.'
                : 'Confirmaste la entrega del regalo.',
            'movement' => $movement,
        ]);
    }
}
