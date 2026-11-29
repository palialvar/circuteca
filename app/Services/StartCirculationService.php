<?php

namespace App\Services;

use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Inicia préstamos y regalos preservando el estado anterior del ejemplar y su historial.
 */
class StartCirculationService
{
    /**
     * Recibe los servicios que esta clase necesita mediante inyección de dependencias.
     */
    public function __construct(
        private ActivityRecorder $activities
    ) {}

    /**
     * Comprueba propiedad y movimientos activos antes de registrar destinatario, estado y actividad.
     *
     * @param  array<string, mixed>  $input  Datos previamente validados por el controlador.
     */
    public function start(
        User $owner,
        LibraryItem $libraryItem,
        array $input,
        ?BookRequest $reservation = null
    ): Circulation {
        abort_unless(
            $libraryItem->user_id === $owner->id,
            403,
            'Solo podés registrar movimientos de tus propios ejemplares.'
        );

        return DB::transaction(function () use (
            $owner,
            $libraryItem,
            $input,
            $reservation
        ) {
            $item = LibraryItem::whereKey($libraryItem->id)
                ->where('user_id', $owner->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasActiveMovement = $item->circulations()
                ->whereIn('status', Circulation::ACTIVE_STATUSES)
                ->exists();

            abort_if(
                $hasActiveMovement,
                409,
                'Este ejemplar ya tiene un movimiento pendiente de finalizar.'
            );

            $isLoan = $input['type'] === 'loan';
            $previousAvailability = $item->availability_status;

            if ($previousAvailability === 'loaned' && $isLoan) {
                $previousAvailability =
                    $input['previous_availability'] ?? null;

                if (! in_array(
                    $previousAvailability,
                    LibraryItem::MANUAL_AVAILABILITY_STATUSES,
                    true
                )) {
                    throw ValidationException::withMessages([
                        'previous_availability' => 'Indicá qué disponibilidad debe recuperar este préstamo al devolverse.',
                    ]);
                }
            } else {
                abort_unless(
                    in_array(
                        $previousAvailability,
                        LibraryItem::MANUAL_AVAILABILITY_STATUSES,
                        true
                    ),
                    409,
                    'El ejemplar no está disponible para registrar otro movimiento.'
                );
            }

            $recipient = $this->resolveRecipient(
                $owner,
                $item,
                $input,
                $reservation
            );

            $item->load('book');

            $movement = Circulation::create([
                'user_id' => $owner->id,
                'library_item_id' => $item->id,
                'book_id' => $item->book_id,
                'recipient_user_id' => $recipient['id'],
                'recipient_name' => $recipient['name'],
                'book_title' => $item->book->title,
                'type' => $input['type'],
                'status' => $isLoan ? 'loaned' : 'pending_delivery',
                'previous_availability' => $previousAvailability,
                'started_on' => $input['started_on'],
                'completed_on' => null,
            ]);

            $item->update([
                'availability_status' => $isLoan
                    ? 'loaned'
                    : 'gift_pending',
            ]);

            BookRequest::where('library_item_id', $item->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'unavailable',
                    'closed_at' => now(),
                    'updated_at' => now(),
                ]);

            $description = $isLoan
                ? 'Prestaste "'.$movement->book_title.'" a '
                    .$movement->recipient_name.'.'
                : 'Dejaste pendiente la entrega de "'
                    .$movement->book_title.'" a '
                    .$movement->recipient_name.'.';

            $this->activities->record(
                $owner->id,
                $isLoan
                    ? 'circulation.loan_started'
                    : 'circulation.gift_pending',
                $description,
                [
                    'circulation_id' => $movement->id,
                    'library_item_id' => $item->id,
                    'book_id' => $item->book_id,
                    'title' => $movement->book_title,
                    'recipient_user_id' => $movement->recipient_user_id,
                    'recipient_name' => $movement->recipient_name,
                    'started_on' => $input['started_on'],
                ]
            );

            return $movement;
        }, 3);
    }

    /**
     * Resuelve un nombre externo o un destinatario activo autorizado por el círculo o la reserva.
     *
     * @param  array<string, mixed>  $input  Datos previamente validados por el controlador.
     * @return array{id: int|null, name: string} Identidad del destinatario y nombre histórico.
     *
     * @throws ValidationException Si el destinatario registrado no está activo o no pertenece al círculo.
     * @throws HttpException Si la reserva no coincide con el ejemplar o destinatario.
     */
    private function resolveRecipient(
        User $owner,
        LibraryItem $item,
        array $input,
        ?BookRequest $reservation
    ): array {
        if ($input['recipient_type'] === 'external') {
            return [
                'id' => null,
                'name' => $input['recipient_name'],
            ];
        }

        $recipientId = (int) $input['recipient_user_id'];

        if ($recipientId === $owner->id) {
            throw ValidationException::withMessages([
                'recipient_user_id' => 'No podés seleccionarte como destinatario.',
            ]);
        }

        if ($reservation !== null && $input['type'] === 'gift') {
            $acceptedReservation = BookRequest::whereKey(
                $reservation->id
            )
                ->where('library_item_id', $item->id)
                ->where('owner_id', $owner->id)
                ->where('requester_id', $recipientId)
                ->where('type', 'gift')
                ->where('status', 'reserved')
                ->whereIn(
                    'previous_availability',
                    LibraryItem::GIFT_AVAILABILITY_STATUSES
                )
                ->lockForUpdate()
                ->first();

            abort_unless(
                $acceptedReservation
                    && in_array(
                        $item->availability_status,
                        LibraryItem::GIFT_AVAILABILITY_STATUSES,
                        true
                    ),
                409,
                'La reserva de regalo no coincide con este ejemplar o destinatario.'
            );
        } else {
            $friendship = Friendship::where(
                'user_low_id',
                min($owner->id, $recipientId)
            )
                ->where(
                    'user_high_id',
                    max($owner->id, $recipientId)
                )
                ->where('status', 'accepted')
                ->lockForUpdate()
                ->first();

            if (! $friendship) {
                throw ValidationException::withMessages([
                    'recipient_user_id' => 'Seleccioná una persona de tu círculo.',
                ]);
            }
        }

        $recipient = User::select('id', 'name')
            ->whereKey($recipientId)
            ->where('is_active', true)
            ->first();

        if (! $recipient) {
            throw ValidationException::withMessages([
                'recipient_user_id' => 'La persona seleccionada ya no está disponible.',
            ]);
        }

        return [
            'id' => $recipient->id,
            'name' => $recipient->name,
        ];
    }
}
