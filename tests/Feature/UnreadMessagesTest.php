<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UnreadMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function message(Conversation $chat, User $sender): Message
    {
        return $chat->messages()->create(['sender_id' => $sender->id, 'client_id' => (string) Str::uuid(), 'body' => 'Hola']);
    }

    public function test_reading_is_private_persistent_and_only_clears_messages_received_up_to_the_confirmed_id(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $chat = Conversation::query()->create(['user_low_id' => $ana->id, 'user_high_id' => $bruno->id]);
        $first = $this->message($chat, $ana);
        $this->actingAs($ana)->getJson('/api/conversations/unread-summary')->assertOk()->assertJsonPath('has_unread_messages', false);
        $this->actingAs($bruno)->getJson('/api/conversations/unread-summary')->assertOk()->assertJsonPath('has_unread_messages', true);
        $second = $this->message($chat, $ana);
        $this->postJson('/api/conversations/'.$chat->id.'/read', ['message_id' => $first->id])->assertOk();
        $this->getJson('/api/conversations/unread-summary')->assertJsonPath('has_unread_messages', true);
        $before = $chat->fresh()->updated_at;
        $this->postJson('/api/conversations/'.$chat->id.'/read', ['message_id' => $second->id])->assertOk();
        $this->postJson('/api/conversations/'.$chat->id.'/read', ['message_id' => $first->id])->assertOk();
        $this->assertSame($second->id, $chat->fresh()->high_last_read_id);
        $this->assertTrue($before->equalTo($chat->fresh()->updated_at));
        $this->actingAs($bruno->fresh())->getJson('/api/conversations/unread-summary')->assertJsonPath('has_unread_messages', false);
        $reply = $this->message($chat, $bruno);
        $this->actingAs($ana)->getJson('/api/conversations/unread-summary')->assertJsonPath('has_unread_messages', true);
        $this->postJson('/api/conversations/'.$chat->id.'/read', ['message_id' => $reply->id])->assertOk();
        $this->getJson('/api/conversations/unread-summary')->assertJsonPath('has_unread_messages', false);
    }

    public function test_reading_one_chat_does_not_clear_another_and_cannot_change_another_users_reading(): void
    {
        [$ana, $bruno, $other] = User::factory()->count(3)->create()->all();
        $chat = Conversation::query()->create(['user_low_id' => $ana->id, 'user_high_id' => $bruno->id]);
        $otherChat = Conversation::query()->create(['user_low_id' => $ana->id, 'user_high_id' => $other->id]);
        $message = $this->message($chat, $bruno);
        $otherMessage = $this->message($otherChat, $other);
        $this->actingAs($other)->postJson('/api/conversations/'.$chat->id.'/read', ['message_id' => $message->id])->assertNotFound();
        $this->actingAs($ana)->postJson('/api/conversations/'.$chat->id.'/read', ['message_id' => $otherMessage->id])->assertNotFound();
        $this->postJson('/api/conversations/'.$chat->id.'/read', [])->assertUnprocessable();
        $this->postJson('/api/conversations/'.$chat->id.'/read', ['message_id' => $message->id])->assertOk();
        $this->getJson('/api/conversations/unread-summary')->assertJsonPath('has_unread_messages', true);
        $this->postJson('/api/conversations/'.$otherChat->id.'/read', ['message_id' => $otherMessage->id])->assertOk();
        $this->getJson('/api/conversations/unread-summary')->assertJsonPath('has_unread_messages', false);
    }

    public function test_guests_cannot_consult_or_change_unread_state(): void
    {
        $this->getJson('/api/conversations/unread-summary')->assertUnauthorized();
        $this->postJson('/api/conversations/1/read', ['message_id' => 1])->assertUnauthorized();
    }
}
