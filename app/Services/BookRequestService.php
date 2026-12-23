<?php

namespace App\Services;

use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use App\Notifications\BookRequestReceivedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coordina solicitudes, reservas y entregas con bloqueos y transacciones de base de datos.
 */
class BookRequestService
{
    /**
     * Recibe los servicios que esta clase necesita mediante inyección de dependencias.
     */
    public function __construct(
        private ActivityRecorder $activities,
        private StartCirculationService $starter,
        private CompleteCirculationService $completer,
    ) {}

    /**
     * Comprueba cuentas activas, tipo de solicitud y pertenencia al círculo para préstamos.
     */
    private function authorizeRequest(
        int $ownerId,
        int $requesterId,
        string $type
    ): void {
        abort_unless(
            User::whereIn('id', [$ownerId, $requesterId])->where('is_active', true)->count()
                === ($ownerId === $requesterId ? 1 : 2),
            409,
            'La cuenta de una de las personas está desactivada.'
        );

        abort_if(
            $ownerId === $requesterId,
            403,
            'No podés solicitar un ejemplar de tu propia biblioteca.'
        );

        abort_unless(
            in_array($type, Circulation::TYPES, true),
            422,
            'El tipo de solicitud no es válido.'
        );

        if ($type === 'gift') {
            return;
        }

        $friendship = Friendship::where(
            'user_low_id',
            min($ownerId, $requesterId)
        )
            ->where(
                'user_high_id',
                max($ownerId, $requesterId)
            )
            ->where('status', 'accepted')
            ->lockForUpdate()
            ->first();

        abort_unless(
            $friendship,
            403,
            'Solo podés solicitar préstamos a personas de tu círculo.'
        );
    }

    /**
     * Crea una solicitud si el ejemplar está disponible y no existe una solicitud activa duplicada.
     */
    public function create(
        User $requester,
        LibraryItem $libraryItem,
        string $type
    ): BookRequest {
        return DB::transaction(function () use (
            $requester,
            $libraryItem,
            $type
        ) {
            $item = LibraryItem::whereKey($libraryItem->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeRequest(
                $item->user_id,
                $requester->id,
                $type
            );

            $allowedStatuses = $type === 'loan'
                ? LibraryItem::LOAN_AVAILABILITY_STATUSES
                : LibraryItem::GIFT_AVAILABILITY_STATUSES;

            abort_unless(
                in_array(
                    $item->availability_status,
                    $allowedStatuses,
                    true
                )
                    && ! $item->activeCirculation()->exists()
                    && ! $item->activeReservation()->exists(),
                409,
                'Este ejemplar ya no está disponible para esa solicitud.'
            );

            $request = BookRequest::firstOrNew([
                'library_item_id' => $item->id,
                'requester_id' => $requester->id,
                'type' => $type,
            ]);

            abort_if(
                $request->exists
                    && in_array(
                        $request->status,
                        ['pending', 'reserved'],
                        true
                    ),
                409,
                'Ya tenés una solicitud pendiente o una reserva para este ejemplar.'
            );

            $request->fill([
                'owner_id' => $item->user_id,
                'status' => 'pending',
                'circulation_id' => null,
                'previous_availability' => null,
                'reserved_at' => null,
                'closed_at' => null,
            ])->save();

            if ($type === 'gift') {
                $request->update([
                    'previous_availability' => $item->availability_status,
                    'reserved_at' => now(),
                ]);
                $item->update(['availability_status' => 'reserved']);
                BookRequest::where('library_item_id', $item->id)
                    ->where('status', 'pending')->whereKeyNot($request->id)
                    ->update(['status' => 'unavailable', 'closed_at' => now()]);
            }

            $this->record(
                $request,
                'requested',
                'Recibiste una solicitud de libro.'
            );

            $request->owner->notify(new BookRequestReceivedNotification($request->id));
            app(PushNotifier::class)->send($request->owner_id, 'book_request', $request->id);

            return $request;
        }, 3);
    }

    /**
     * Valida quién responde y reserva, rechaza o cancela el ejemplar de forma atómica.
     */
    public function respond(
        User $actor,
        BookRequest $bookRequest,
        string $action
    ): BookRequest {
        $isOwner = $bookRequest->owner_id === $actor->id;

        abort_unless(
            $isOwner
                || (
                    $action === 'cancel'
                    && $bookRequest->requester_id === $actor->id
                ),
            403
        );

        return DB::transaction(function () use (
            $actor,
            $bookRequest,
            $action
        ) {
            $item = LibraryItem::whereKey(
                $bookRequest->library_item_id
            )
                ->lockForUpdate()
                ->firstOrFail();

            $request = BookRequest::whereKey($bookRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            $isOwner = $request->owner_id === $actor->id;

            abort_unless(
                $isOwner
                    || (
                        $action === 'cancel'
                        && $request->requester_id === $actor->id
                    ),
                403
            );

            if ($action === 'accept') {
                abort_unless(
                    $isOwner && $request->status === 'pending',
                    409,
                    'La solicitud ya fue respondida.'
                );

                $this->authorizeRequest(
                    $request->owner_id,
                    $request->requester_id,
                    $request->type
                );

                $allowedStatuses = $request->type === 'loan'
                    ? LibraryItem::LOAN_AVAILABILITY_STATUSES
                    : LibraryItem::GIFT_AVAILABILITY_STATUSES;

                $alreadyHeld = $request->type === 'gift'
                    && $item->availability_status === 'reserved'
                    && $request->previous_availability !== null;

                abort_unless(
                    ($alreadyHeld || in_array(
                        $item->availability_status,
                        $allowedStatuses,
                        true
                    ))
                        && ! $item->activeCirculation()->exists()
                        && ! $item->activeReservation()->whereKeyNot($request->id)->exists(),
                    409,
                    'El ejemplar ya no está disponible.'
                );

                $request->update([
                    'status' => 'reserved',
                    'reserved_at' => $request->reserved_at ?? now(),
                    'previous_availability' => $alreadyHeld ? $request->previous_availability : $item->availability_status,
                ]);

                $item->update([
                    'availability_status' => 'reserved',
                ]);

                BookRequest::where('library_item_id', $item->id)
                    ->where('status', 'pending')
                    ->whereKeyNot($request->id)
                    ->update([
                        'status' => 'unavailable',
                        'closed_at' => now(),
                        'updated_at' => now(),
                    ]);
            } elseif ($action === 'reject') {
                abort_unless(
                    $isOwner && $request->status === 'pending',
                    409,
                    'La solicitud ya fue respondida.'
                );

                if ($request->type === 'gift' && $request->previous_availability !== null) {
                    $item->update(['availability_status' => $request->previous_availability]);
                }

                $request->update([
                    'status' => 'rejected',
                    'closed_at' => now(),
                ]);
            } else {
                abort_unless(
                    $action === 'cancel'
                        && in_array(
                            $request->status,
                            ['pending', 'reserved'],
                            true
                        ),
                    409,
                    'Esta solicitud ya está cerrada.'
                );

                if ($request->status === 'reserved'
                    || ($request->type === 'gift' && $request->previous_availability !== null)) {
                    abort_unless(
                        $item->availability_status === 'reserved'
                            && in_array(
                                $request->previous_availability,
                                LibraryItem::MANUAL_AVAILABILITY_STATUSES,
                                true
                            ),
                        409,
                        'La reserva no coincide con el estado del ejemplar.'
                    );

                    $item->update([
                        'availability_status' => $request->previous_availability,
                    ]);
                }

                $request->update([
                    'status' => 'cancelled',
                    'closed_at' => now(),
                ]);
            }

            $this->record(
                $request,
                $request->status,
                'Se actualizó una solicitud de libro.'
            );

            return $request;
        }, 3);
    }

    /**
     * Comprueba la reserva y registra la entrega física junto con su movimiento de circulación.
     */
    public function deliver(
        User $owner,
        BookRequest $bookRequest,
        string $date
    ): Circulation {
        abort_unless(
            $bookRequest->owner_id === $owner->id,
            403
        );

        return DB::transaction(function () use (
            $owner,
            $bookRequest,
            $date
        ) {
            $item = LibraryItem::whereKey(
                $bookRequest->library_item_id
            )
                ->lockForUpdate()
                ->firstOrFail();

            $request = BookRequest::whereKey($bookRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $request->owner_id === $owner->id
                    && $item->user_id === $owner->id,
                403
            );

            abort_unless(
                $request->status === 'reserved'
                    && $item->availability_status === 'reserved'
                    && $request->reserved_at !== null,
                409,
                'Esta solicitud no tiene una reserva activa.'
            );

            $this->authorizeRequest(
                $owner->id,
                $request->requester_id,
                $request->type
            );

            if ($date < $request->reservationDate()) {
                throw ValidationException::withMessages([
                    'started_on' => 'La entrega no puede ser anterior a la reserva.',
                ]);
            }

            abort_unless(
                in_array(
                    $request->previous_availability,
                    LibraryItem::MANUAL_AVAILABILITY_STATUSES,
                    true
                ),
                409,
                'La disponibilidad anterior de la reserva no es válida.'
            );

            // La disponibilidad y el movimiento cambian dentro
            // de la misma transaccion.
            $item->update([
                'availability_status' => $request->previous_availability,
            ]);

            $movement = $this->starter->start(
                $owner,
                $item,
                [
                    'type' => $request->type,
                    'recipient_type' => 'circle',
                    'recipient_user_id' => $request->requester_id,
                    'started_on' => $date,
                ],
                $request->type === 'gift' ? $request : null
            );

            if ($request->type === 'gift') {
                $movement = $this->completer->complete(
                    $owner,
                    $movement,
                    $date
                );
            }

            $request->update([
                'status' => 'fulfilled',
                'circulation_id' => $movement->id,
                'closed_at' => now(),
            ]);

            $this->record(
                $request,
                'fulfilled',
                'Registraste la entrega de un libro reservado.'
            );

            return $movement;
        }, 3);
    }

    /**
     * Registra en la actividad del propietario un evento de solicitud con libro y solicitante.
     */
    private function record(
        BookRequest $request,
        string $event,
        string $description
    ): void {
        $request->loadMissing([
            'libraryItem.book',
            'requester',
        ]);

        $description .= ' "'
            .$request->libraryItem->book->title
            .'" · '
            .$request->requester->name;

        $this->activities->record(
            $request->owner_id,
            'book_request.'.$event,
            $description,
            [
                'book_request_id' => $request->id,
                'library_item_id' => $request->library_item_id,
            ]
        );
    }
}
