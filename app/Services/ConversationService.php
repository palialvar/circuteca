<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Centraliza participantes, privacidad y escritura atómica del chat. */
class ConversationService
{
    /** Abre la conversación existente o crea una sola para la pareja en ambos sentidos. */
    public function start(User $sender, User $recipient): Conversation
    {
        if ($sender->id === $recipient->id) {
            throw ValidationException::withMessages(['user_id' => 'Elegí otra persona para conversar.']);
        }

        abort_unless($recipient->is_active, 404, 'Esta cuenta no está disponible.');

        return Conversation::query()->firstOrCreate([
            'user_low_id' => min($sender->id, $recipient->id),
            'user_high_id' => max($sender->id, $recipient->id),
        ]);
    }

    /** Restringe la lectura y escritura a las dos personas participantes. */
    public function authorize(User $viewer, Conversation $conversation): void
    {
        abort_unless(in_array($viewer->id, [$conversation->user_low_id, $conversation->user_high_id], true), 404);
    }

    /** Guarda un mensaje y actualiza el orden del chat; reintentar conserva el mensaje original. */
    public function send(User $sender, Conversation $conversation, array $input): Message
    {
        $this->authorize($sender, $conversation);

        $images = app(MessageImageService::class);
        $path = null;
        $disk = null;
        try {
            return DB::transaction(function () use ($sender, $conversation, $input, $images, &$path, &$disk) {
                $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
                $recipientId = $locked->user_low_id === $sender->id ? $locked->user_high_id : $locked->user_low_id;
                if (! User::query()->whereKey($recipientId)->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages(['body' => 'Esta cuenta está desactivada. No podés enviarle mensajes.']);
                }
                $existing = $locked->messages()->where('sender_id', $sender->id)->where('client_id', $input['client_id'])->first();
                if ($existing) {
                    return $existing;
                }
                if (isset($input['image'])) {
                    $disk = $images->diskName();
                    $path = $images->store($input['image'], $disk);
                }
                $message = $locked->messages()->create([
                    'sender_id' => $sender->id,
                    'client_id' => $input['client_id'],
                    'body' => $input['body'] ?? '',
                    'image_path' => $path,
                    'image_disk' => $disk,
                ]);
                $locked->touch();
                app(PushNotifier::class)->send($recipientId, 'message', $message->id);
                return $message;
            });
        } catch (Throwable $error) {
            if ($path && $disk) {
                $images->delete($path, $disk);
            }
            throw $error;
        }
    }

    /** Identifica las personas cuya foto ya puede ver el usuario por una amistad aceptada. */
    public function circleIds(User $viewer): array
    {
        return Friendship::query()->where('status', 'accepted')
            ->where(fn ($query) => $query->where('user_low_id', $viewer->id)->orWhere('user_high_id', $viewer->id))
            ->get(['user_low_id', 'user_high_id'])
            ->map(fn (Friendship $friendship) => $friendship->user_low_id === $viewer->id
                ? $friendship->user_high_id : $friendship->user_low_id)->all();
    }

    /** Serializa exclusivamente datos permitidos; no publica correos ni rutas de fotos privadas. */
    public function conversationData(Conversation $conversation, User $viewer, array $circleIds): array
    {
        $person = $conversation->user_low_id === $viewer->id ? $conversation->highUser : $conversation->lowUser;
        $inCircle = $person->is_active && in_array($person->id, $circleIds, true);

        return [
            'id' => $conversation->id,
            'person' => [
                'id' => $person->id,
                'name' => $person->name,
                'is_active' => $person->is_active,
                'in_circle' => $inCircle,
                'photo_url' => $inCircle && $person->photo_path
                    ? '/api/circle/'.$person->id.'/photo?v='.$person->updated_at->getTimestamp() : null,
            ],
            'last_message' => $conversation->latestMessage ? $this->messageData($conversation->latestMessage) : null,
            'updated_at' => $conversation->updated_at->toISOString(),
        ];
    }

    /** Devuelve el texto y los identificadores públicos del mensaje. */
    public function messageData(Message $message): array
    {
        return [
            'id' => $message->id,
            'sender_id' => $message->sender_id,
            'body' => $message->body,
            'image_url' => $message->image_path ? '/api/messages/'.$message->id.'/image' : null,
            'created_at' => $message->created_at->toISOString(),
        ];
    }
}
