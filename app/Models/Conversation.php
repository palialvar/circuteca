<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Conversación privada y única entre dos cuentas, ordenadas por identificador. */
#[Fillable(['user_low_id', 'user_high_id'])]
class Conversation extends Model
{
    /** @return BelongsTo<User, $this> Persona de menor identificador. */
    public function lowUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_low_id');
    }

    /** @return BelongsTo<User, $this> Persona de mayor identificador. */
    public function highUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_high_id');
    }

    /** @return HasMany<Message, $this> Mensajes pertenecientes a esta conversación. */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasOne<Message, $this> Último mensaje para la vista previa del listado. */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }
}
