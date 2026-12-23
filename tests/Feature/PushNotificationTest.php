<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Conversation;
use App\Models\LibraryItem;
use App\Models\Message;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\ActivityPushNotification;
use App\Notifications\Channels\WebPushChannel;
use GuzzleHttp\Psr7\Request as HttpRequest;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Mockery;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['webpush.enabled' => true, 'webpush.public_key' => 'test-public', 'webpush.private_key' => 'test-private']);
    }

    private function subscription(string $suffix = 'one'): array
    {
        return ['endpoint' => 'https://fcm.googleapis.com/wp/'.$suffix,
            'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('B', 22)]];
    }

    private function device(User $user, string $suffix = 'one'): PushSubscription
    {
        $data = $this->subscription($suffix);
        return PushSubscription::create(['user_id' => $user->id,
            'endpoint_hash' => hash('sha256', $data['endpoint']), 'subscription' => $data]);
    }

    private function message(User $sender, User $recipient): Message
    {
        $chat = Conversation::create(['user_low_id' => min($sender->id, $recipient->id), 'user_high_id' => max($sender->id, $recipient->id)]);
        return Message::create(['conversation_id' => $chat->id, 'sender_id' => $sender->id,
            'client_id' => Str::uuid(), 'body' => 'Contenido privado que no debe aparecer en el aviso']);
    }

    public function test_device_registration_is_authenticated_private_and_idempotent(): void
    {
        $this->getJson('/api/push/config')->assertUnauthorized();
        $this->postJson('/api/push/subscriptions', $this->subscription())->assertUnauthorized();
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/push/config')->assertOk()
            ->assertJsonPath('public_key', 'test-public')->assertJsonMissingPath('private_key');
        $this->postJson('/api/push/subscriptions', $this->subscription())->assertCreated();
        $this->postJson('/api/push/subscriptions', $this->subscription())->assertCreated();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $raw = DB::table('push_subscriptions')->value('subscription');
        $this->assertStringNotContainsString('fcm.googleapis.com', $raw);
        $this->assertStringNotContainsString(str_repeat('B', 22), $raw);
        $this->postJson('/api/push/subscriptions/status', ['endpoint' => $this->subscription()['endpoint']])
            ->assertOk()->assertJsonPath('subscribed', true);
    }

    public function test_only_supported_https_endpoints_and_valid_key_shapes_are_accepted(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['http://fcm.googleapis.com/wp/a', 'https://127.0.0.1/push', 'https://example.com/push',
            'https://fcm.googleapis.com.evil.example/push', 'https://user@fcm.googleapis.com/wp/a',
            'https://fcm.googleapis.com:8443/wp/a'] as $endpoint) {
            $this->postJson('/api/push/subscriptions', [...$this->subscription(), 'endpoint' => $endpoint])
                ->assertUnprocessable()->assertJsonValidationErrors('endpoint');
        }
        $this->postJson('/api/push/subscriptions', [...$this->subscription(), 'keys' => ['auth' => 'bad', 'p256dh' => 'bad']])
            ->assertUnprocessable()->assertJsonValidationErrors(['keys.auth', 'keys.p256dh']);
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_other_accounts_cannot_remove_or_claim_a_device_without_its_keys(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $device = $this->device($owner);
        $this->actingAs($other)->deleteJson('/api/push/subscriptions', ['endpoint' => $this->subscription()['endpoint']])->assertOk();
        $this->assertDatabaseHas('push_subscriptions', ['id' => $device->id, 'user_id' => $owner->id]);
        $forged = $this->subscription();
        $forged['keys']['auth'] = str_repeat('C', 22);
        $this->postJson('/api/push/subscriptions', $forged)->assertConflict();
        $this->postJson('/api/push/subscriptions', $this->subscription())->assertCreated();
        $this->assertDatabaseHas('push_subscriptions', ['id' => $device->id, 'user_id' => $other->id]);
        $this->assertDatabaseCount('push_subscriptions', 1);
    }

    public function test_logout_removes_only_this_device_and_unconfigured_servers_do_not_subscribe(): void
    {
        $owner = User::factory()->create();
        $this->device($owner);
        $second = $this->device($owner, 'second');
        $this->actingAs($owner)->postJson('/api/logout', ['push_endpoint' => $this->subscription()['endpoint']])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertDatabaseHas('push_subscriptions', ['id' => $second->id]);
        config(['webpush.enabled' => false]);
        $this->actingAs($owner)->postJson('/api/push/subscriptions', $this->subscription())->assertStatus(503);
        $this->getJson('/api/push/config')->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('public_key', null);
    }

    public function test_new_messages_and_requests_notify_the_recipient_once(): void
    {
        Notification::fake();
        $sender = User::factory()->create();
        $owner = User::factory()->create();
        $this->device($owner);
        $chat = Conversation::create(['user_low_id' => min($sender->id, $owner->id), 'user_high_id' => max($sender->id, $owner->id)]);
        $input = ['body' => 'Hola', 'client_id' => (string) Str::uuid()];
        $this->actingAs($sender)->postJson('/api/conversations/'.$chat->id.'/messages', $input)->assertCreated();
        $this->postJson('/api/conversations/'.$chat->id.'/messages', $input)->assertOk();
        Notification::assertSentToTimes($owner, ActivityPushNotification::class, 1);
        Notification::assertNotSentTo($sender, ActivityPushNotification::class);
        $this->postJson('/api/friendships', ['user_id' => $owner->id])->assertCreated();
        $this->postJson('/api/friendships', ['user_id' => $owner->id])->assertConflict();
        Notification::assertSentToTimes($owner, ActivityPushNotification::class, 2);

        $book = Book::create(['identity_key' => 'push-book', 'title' => 'Un libro', 'authors' => []]);
        $item = LibraryItem::create(['user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'read', 'availability_status' => 'available_for_loan_and_gift']);
        $this->postJson('/api/library/'.$item->id.'/requests', ['type' => 'gift'])->assertCreated();
        Notification::assertSentToTimes($owner, ActivityPushNotification::class, 3);
        $entry = BookRequest::firstOrFail();
        $this->assertSame('pending', $entry->status);
        $this->assertNotNull((new ActivityPushNotification('book_request', $entry->id))->payload($owner));
        $entry->update(['status' => 'reserved']);
        $this->assertNotNull((new ActivityPushNotification('book_request', $entry->id))->payload($owner));
        $entry->update(['status' => 'cancelled']);
        $this->assertNull((new ActivityPushNotification('book_request', $entry->id))->payload($owner));
    }

    public function test_push_omits_read_messages_and_never_includes_message_contents(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $message = $this->message($sender, $recipient);
        $notification = new ActivityPushNotification('message', $message->id);
        $payload = $notification->payload($recipient);
        $this->assertSame('/mensajes?user='.$sender->id, $payload['url']);
        $this->assertStringNotContainsString($message->body, json_encode($payload));
        $this->assertNull($notification->payload($sender));
        $this->assertNull($notification->payload(User::factory()->create()));
        $chat = $message->conversation;
        $chat->forceFill([$chat->user_low_id === $recipient->id ? 'low_last_read_id' : 'high_last_read_id' => $message->id])->save();
        $this->assertNull($notification->payload($recipient));
    }

    public function test_expired_subscriptions_are_removed_without_affecting_another_account(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $message = $this->message($sender, $recipient);
        $device = $this->device($recipient);
        $other = $this->device($sender, 'other');
        $transport = Mockery::mock(WebPush::class);
        $transport->shouldReceive('sendOneNotification')->once()->andReturn(new MessageSentReport(
            new HttpRequest('POST', $this->subscription()['endpoint']), new Response(410), false, 'Expired'
        ));
        $this->app->instance(WebPush::class, $transport);
        (new WebPushChannel)->send($recipient, new ActivityPushNotification('message', $message->id));
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $device->id]);
        $this->assertDatabaseHas('push_subscriptions', ['id' => $other->id]);
    }
}
