<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Conserva un préstamo o regalo del ejemplar y los datos históricos de su destinatario.
 */
#[Fillable([
    'user_id',
    'library_item_id',
    'book_id',
    'recipient_user_id',
    'recipient_name',
    'book_title',
    'type',
    'status',
    'previous_availability',
    'started_on',
    'completed_on',
])]
class Circulation extends Model
{
    public const TYPES = ['loan', 'gift'];

    public const LOAN_STATUSES = ['loaned', 'returned'];

    public const GIFT_STATUSES = ['pending_delivery', 'delivered'];

    public const ACTIVE_STATUSES = ['loaned', 'pending_delivery'];

    /**
     * Define las conversiones de los atributos al leer y guardar el modelo.
     *
     * @return array<string, string> Tipos de conversión por atributo.
     */
    protected function casts(): array
    {
        return [
            'started_on' => 'date:Y-m-d',
            'completed_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Relaciona el movimiento con el propietario que lo registró.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relaciona el movimiento con el ejemplar físico registrado.
     *
     * @return BelongsTo<LibraryItem, $this>
     */
    public function libraryItem(): BelongsTo
    {
        return $this->belongsTo(LibraryItem::class);
    }

    /**
     * Relaciona el movimiento con la edición del catálogo.
     *
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * Relaciona el movimiento con su destinatario registrado, cuando existe.
     *
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }
}