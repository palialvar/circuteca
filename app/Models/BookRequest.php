<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa una solicitud de préstamo o regalo y su eventual reserva.
 */
#[Fillable([
    'library_item_id', 'requester_id', 'owner_id', 'circulation_id',
    'type', 'status', 'previous_availability', 'reserved_at', 'closed_at',
])]
class BookRequest extends Model
{
    public const STATUSES = ['pending', 'reserved', 'rejected', 'cancelled', 'fulfilled', 'unavailable'];

    /**
     * Define las conversiones de los atributos al leer y guardar el modelo.
     *
     * @return array<string, string> Tipos de conversión por atributo.
     */
    protected function casts(): array
    {
        return ['reserved_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /**
     * Devuelve la fecha de reserva en la zona horaria de circulación, o null si no hay reserva.
     */
    public function reservationDate(): ?string
    {
        return $this->reserved_at?->copy()
            ->setTimezone(config('circulation.timezone'))
            ->toDateString();
    }

    /**
     * Relaciona la solicitud con el ejemplar solicitado.
     *
     * @return BelongsTo<LibraryItem, $this>
     */
    public function libraryItem(): BelongsTo
    {
        return $this->belongsTo(LibraryItem::class);
    }

    /**
     * Relaciona la solicitud con la persona que la envió.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * Relaciona la solicitud con la persona propietaria del ejemplar.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
