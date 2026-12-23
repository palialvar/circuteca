<?php

namespace App\Notifications;

use App\Models\BookRequest;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Services\PushNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

class ActivityPushNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 60;

    public function __construct(public string $kind, public int $recordId) {}

    public function backoff(): array { return [30, 120]; }

    public function via(User $notifiable): array { return [WebPushChannel::class]; }

    public function payload(User $recipient): ?array
    {
        if (! PushNotifier::enabled() || ! $recipient->is_active) return null;
        $body = null;
        $url = '/circulo';
        if ($this->kind === 'message') {
            $message = Message::with(['sender', 'conversation'])->find($this->recordId);
            if (! $message || ! $message->sender?->is_active) return null;
            $chat = $message->conversation;
            if (! in_array($recipient->id, [$chat->user_low_id, $chat->user_high_id], true)
                || $message->sender_id === $recipient->id) return null;
            $lastRead = $chat->user_low_id === $recipient->id ? $chat->low_last_read_id : $chat->high_last_read_id;
            if ($lastRead >= $message->id) return null;
            $body = $message->sender->name.' te envió un mensaje.';
            $url = '/mensajes?user='.$message->sender_id;
        } elseif ($this->kind === 'book_request') {
            $request = BookRequest::with(['requester', 'libraryItem.book'])->find($this->recordId);
            if (! $request || $request->owner_id !== $recipient->id
                || ! in_array($request->status, ['pending', 'reserved'], true) || ! $request->requester?->is_active) return null;
            $body = $request->requester->name.' te solicitó un libro como '.($request->type === 'loan' ? 'préstamo.' : 'regalo.');
        } elseif ($this->kind === 'circle_request') {
            $friendship = Friendship::find($this->recordId);
            if (! $friendship || $friendship->status !== 'pending' || $friendship->requested_by_id === $recipient->id
                || ! in_array($recipient->id, [$friendship->user_low_id, $friendship->user_high_id], true)) return null;
            $sender = User::whereKey($friendship->requested_by_id)->where('is_active', true)->first();
            if (! $sender) return null;
            $body = $sender->name.' quiere sumarte a su Círculo.';
        }
        if (! $body) return null;

        return ['title' => 'Circuteca', 'body' => $body, 'url' => $url, 'user_id' => $recipient->id,
            'tag' => $this->kind.'-'.$this->recordId];
    }
}
