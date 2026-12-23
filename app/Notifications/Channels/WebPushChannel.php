<?php

namespace App\Notifications\Channels;

use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\ActivityPushNotification;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

class WebPushChannel
{
    public function send(User $notifiable, ActivityPushNotification $notification): void
    {
        $payload = $notification->payload($notifiable);
        if (! $payload) return;
        $retry = false;
        foreach (PushSubscription::where('user_id', $notifiable->id)->get() as $device) {
            $data = $device->subscription;
            if (! PushSubscription::endpointAllowed($data['endpoint'])) continue;
            $report = app(WebPush::class)->sendOneNotification(Subscription::create($data), json_encode($payload));
            if ($report->isSubscriptionExpired()) {
                PushSubscription::whereKey($device->id)->where('user_id', $notifiable->id)
                    ->where('subscription', $device->getRawOriginal('subscription'))->delete();
            } elseif (! $report->isSuccess()) {
                $retry = true;
            }
        }
        if ($retry) throw new RuntimeException('No se pudo entregar una notificación push.');
    }
}
