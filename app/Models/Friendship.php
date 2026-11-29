<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa una única relación entre dos personas y el estado de su solicitud.
 */
#[Fillable([
    'user_low_id',
    'user_high_id',
    'requested_by_id',
    'status',
])]
class Friendship extends Model
{
    public const STATUSES = [
        'pending',
        'accepted',
        'rejected',
    ];

    /**
     * Relaciona la amistad con la cuenta de menor identificador.
     *
     * @return BelongsTo<User, $this>
     */
    public function lowUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_low_id');
    }

    /**
     * Relaciona la amistad con la cuenta de mayor identificador.
     *
     * @return BelongsTo<User, $this>
     */
    public function highUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_high_id');
    }

    /**
     * Relaciona la amistad con la persona que envió la solicitud.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }
}