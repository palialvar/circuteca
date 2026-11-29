<?php

namespace App\Services;

use App\Models\Circulation;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Finaliza préstamos y regalos manteniendo consistente la disponibilidad del ejemplar.
 */
class CompleteCirculationService
{
    /**
     * Recibe los servicios que esta clase necesita mediante inyección de dependencias.
     */
    public function __construct(
        private ActivityRecorder $activities
    ) {
    }

    /**
     * Registra la devolución o entrega y recupera la visibilidad anterior solo cuando corresponde.
     */
    public function complete(
        User $owner,
        Circulation $circulation,
        string $completedOn
    ): Circulation {
        abort_unless(
            $circulation->user_id === $owner->id,
            403,
            'Solo podés actualizar tus propios movimientos.'
        );

        abort_unless(
            $circulation->library_item_id !== null,
            409,
            'El ejemplar de este movimiento ya no está en tu biblioteca.'
        );

        return DB::transaction(function () use (
            $owner,
            $circulation,
            $completedOn
        ) {
            // Mantiene el mismo orden de bloqueo que el alta de movimientos.
            $item = LibraryItem::whereKey($circulation->library_item_id)
                ->where('user_id', $owner->id)
                ->lockForUpdate()
                ->firstOrFail();

            $movement = Circulation::whereKey($circulation->id)
                ->where('user_id', $owner->id)
                ->where('library_item_id', $item->id)
                ->lockForUpdate()
                ->firstOrFail();

            $isLoan = $movement->type === 'loan';

            $canComplete = (
                $isLoan && $movement->status === 'loaned'
            ) || (
                $movement->type === 'gift'
                && $movement->status === 'pending_delivery'
            );

            abort_unless(
                $canComplete,
                409,
                'Este movimiento ya está cerrado o no puede finalizarse.'
            );

            $expectedAvailability = $isLoan ? 'loaned' : 'gift_pending';

            abort_unless(
                $item->availability_status === $expectedAvailability,
                409,
                'La disponibilidad del ejemplar no coincide con el movimiento.'
            );

            if ($completedOn < $movement->started_on->format('Y-m-d')) {
                throw ValidationException::withMessages([
                    'completed_on' => 'La fecha no puede ser anterior al inicio del movimiento.',
                ]);
            }

            if ($isLoan) {
                $availability = $movement->previous_availability;

                if (!in_array(
                    $availability,
                    LibraryItem::MANUAL_AVAILABILITY_STATUSES,
                    true
                )) {
                    throw ValidationException::withMessages([
                        'previous_availability' => 'El movimiento no tiene una disponibilidad anterior válida.',
                    ]);
                }
            } else {
                $availability = 'gifted';
            }

            $item->update([
                'availability_status' => $availability,
            ]);

            $movement->update([
                'status' => $isLoan ? 'returned' : 'delivered',
                'completed_on' => $completedOn,
            ]);

            $description = $isLoan
                ? 'Registraste la devolución de "'
                    . $movement->book_title . '" por parte de '
                    . $movement->recipient_name . '.'
                : 'Entregaste "' . $movement->book_title . '" a '
                    . $movement->recipient_name . '.';

            $this->activities->record(
                $owner->id,
                $isLoan
                    ? 'circulation.loan_returned'
                    : 'circulation.gift_delivered',
                $description,
                [
                    'circulation_id' => $movement->id,
                    'library_item_id' => $item->id,
                    'book_id' => $movement->book_id,
                    'title' => $movement->book_title,
                    'recipient_user_id' => $movement->recipient_user_id,
                    'recipient_name' => $movement->recipient_name,
                    'completed_on' => $completedOn,
                    'availability_status' => $availability,
                ]
            );

            return $movement;
        }, 3);
    }
}