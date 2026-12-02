<?php

namespace App\Services;

use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Actualiza el destinatario de un préstamo sin alterar sus fechas ni disponibilidad. */
class UpdateCirculationRecipientService
{
    public function __construct(private ActivityRecorder $activities) {}

    /**
     * Valida propiedad, préstamo activo y pertenencia al círculo dentro de una transacción.
     *
     * @param array<string, mixed> $input Datos del destinatario previamente validados.
     */
    public function update(User $owner, Circulation $circulation, array $input): Circulation
    {
        abort_unless($circulation->user_id === $owner->id, 403, 'Solo podés editar tus propios préstamos.');
        abort_if($circulation->library_item_id === null, 409, 'El ejemplar ya no está en tu biblioteca.');

        return DB::transaction(function () use ($owner, $circulation, $input) {
            $item = LibraryItem::whereKey($circulation->library_item_id)
                ->where('user_id', $owner->id)->lockForUpdate()->firstOrFail();
            $movement = Circulation::whereKey($circulation->id)
                ->where('user_id', $owner->id)->where('library_item_id', $item->id)
                ->lockForUpdate()->firstOrFail();

            abort_unless($movement->type === 'loan' && $movement->status === 'loaned'
                && $item->availability_status === 'loaned', 409, 'Solo podés editar el destinatario de un préstamo activo.');
            abort_if(BookRequest::where('circulation_id', $movement->id)->exists(), 409,
                'Este préstamo proviene de una solicitud y debe conservar a su solicitante como destinatario.');

            $recipientId = null;
            $recipientName = $input['recipient_name'] ?? '';
            if ($input['recipient_type'] === 'external' && blank($recipientName)) {
                throw ValidationException::withMessages(['recipient_name' => 'Ingresá el nombre de la persona.']);
            }
            if ($input['recipient_type'] === 'circle') {
                $recipientId = (int) $input['recipient_user_id'];
                $friendship = Friendship::where('user_low_id', min($owner->id, $recipientId))
                    ->where('user_high_id', max($owner->id, $recipientId))
                    ->where('status', 'accepted')->lockForUpdate()->first();
                $recipient = User::whereKey($recipientId)->where('is_active', true)->first();
                if ($recipientId === $owner->id || ! $friendship || ! $recipient) {
                    throw ValidationException::withMessages([
                        'recipient_user_id' => 'Seleccioná una persona activa de Tu Círculo.',
                    ]);
                }
                $recipientName = $recipient->name;
            }

            if ($movement->recipient_user_id === $recipientId && $movement->recipient_name === $recipientName) {
                return $movement;
            }
            $previousName = $movement->recipient_name;
            $movement->update(['recipient_user_id' => $recipientId, 'recipient_name' => $recipientName]);
            $this->activities->record($owner->id, 'circulation.recipient_updated',
                'Actualizaste el destinatario del préstamo de "'.$movement->book_title.'" de '.$previousName.' a '.$recipientName.'.',
                ['circulation_id' => $movement->id, 'library_item_id' => $item->id]);

            return $movement;
        }, 3);
    }
}
