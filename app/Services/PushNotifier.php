<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\ActivityPushNotification;

class PushNotifier
{
    public static function enabled(): bool
    {
        return config('webpush.enabled') && config('webpush.public_key') && config('webpush.private_key');
    }

    public function send(int $userId, string $kind, int $recordId): void
    {
        if (! self::enabled() || ! PushSubscription::where('user_id', $userId)->exists()) return;
        $user = User::whereKey($userId)->where('is_active', true)->first();
        $user?->notify(new ActivityPushNotification($kind, $recordId));
    }
}
