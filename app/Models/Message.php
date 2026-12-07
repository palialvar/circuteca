<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mensaje con texto o imagen privada; el remitente se obtiene de la sesión del servidor. */
#[Fillable(['conversation_id', 'sender_id', 'client_id', 'body', 'image_path', 'image_disk'])]
class Message extends Model
{
    /** @return BelongsTo<Conversation, $this> Conversación a la que pertenece el mensaje. */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> Cuenta que envió el mensaje. */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
