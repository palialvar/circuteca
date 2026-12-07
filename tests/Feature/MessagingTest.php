<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use RefreshDatabase;

    private function startChat(User $sender, User $recipient): int
    {
        return $this->actingAs($sender)->postJson('/api/conversations', ['user_id' => $recipient->id])
            ->assertSuccessful()->json('conversation.id');
    }

    private function send(int $conversationId, string $body = '¡Hola!'): int
    {
        return $this->postJson('/api/conversations/'.$conversationId.'/messages', [
            'body' => $body, 'client_id' => (string) Str::uuid(),
        ])->assertCreated()->json('message.id');
    }

    public function test_active_users_can_start_a_unique_conversation_in_both_directions_without_friendship(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $id = $this->startChat($ana, $bruno);
        $this->assertSame($id, $this->startChat($bruno, $ana));
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('friendships', 0);
        $this->assertDatabaseHas('conversations', ['id' => $id, 'user_low_id' => $ana->id, 'user_high_id' => $bruno->id]);
        $this->getJson('/api/conversations')->assertOk()->assertJsonPath('items.0.person.id', $ana->id);
    }

    public function test_search_and_chat_do_not_expose_email_or_private_photos_to_strangers(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create(['name' => 'Bruno', 'photo_path' => 'profile-photos/private.jpg']);
        $id = $this->startChat($ana, $bruno);
        $this->getJson('/api/users/search?q=Bruno')->assertOk()->assertJsonPath('items.0.photo_url', null);
        $response = $this->getJson('/api/conversations')->assertOk()
            ->assertJsonPath('items.0.person.in_circle', false)->assertJsonPath('items.0.person.photo_url', null);
        $this->assertStringNotContainsString($bruno->email, $response->getContent());
        $this->assertStringNotContainsString('private.jpg', $response->getContent());
        $this->getJson('/api/circle/'.$bruno->id.'/photo')->assertForbidden();

        Friendship::query()->create(['user_low_id' => $ana->id, 'user_high_id' => $bruno->id, 'requested_by_id' => $ana->id, 'status' => 'accepted']);
        $this->getJson('/api/conversations/'.$id.'/messages')->assertOk()
            ->assertJsonPath('conversation.person.in_circle', true)
            ->assertJsonPath('conversation.person.photo_url', '/api/circle/'.$bruno->id.'/photo?v='.$bruno->updated_at->getTimestamp());
    }

    public function test_only_participants_can_read_or_send_and_the_sender_cannot_be_impersonated(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $other = User::factory()->create();
        $id = $this->startChat($ana, $bruno);
        $this->postJson('/api/conversations/'.$id.'/messages', [
            'body' => 'Mensaje privado', 'client_id' => (string) Str::uuid(), 'sender_id' => $other->id,
        ])->assertCreated()->assertJsonPath('message.sender_id', $ana->id);
        $this->actingAs($bruno)->getJson('/api/conversations/'.$id.'/messages')->assertOk()->assertJsonPath('items.0.body', 'Mensaje privado');
        $this->actingAs($other)->getJson('/api/conversations')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson('/api/conversations/'.$id.'/messages')->assertNotFound();
        $this->postJson('/api/conversations/'.$id.'/messages', ['body' => 'No', 'client_id' => (string) Str::uuid()])->assertNotFound();
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_empty_long_invalid_and_self_requests_do_not_create_data(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $this->actingAs($ana)->postJson('/api/conversations', ['user_id' => $ana->id])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson('/api/conversations', [])->assertUnprocessable();
        $this->postJson('/api/conversations', ['user_id' => 9999])->assertNotFound();
        $this->assertDatabaseCount('conversations', 0);
        $id = $this->startChat($ana, $bruno);
        foreach (['', '   ', str_repeat('á', 2001), ['text' => 'Hola']] as $body) {
            $this->postJson('/api/conversations/'.$id.'/messages', ['body' => $body, 'client_id' => (string) Str::uuid()])
                ->assertUnprocessable()->assertJsonValidationErrors('body');
        }
        $this->postJson('/api/conversations/'.$id.'/messages', ['body' => 'Hola', 'client_id' => 'incorrecto'])
            ->assertUnprocessable()->assertJsonValidationErrors('client_id');
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_retries_do_not_duplicate_messages_and_keep_the_original_content(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $id = $this->startChat($ana, $bruno);
        $input = ['body' => 'Hola', 'client_id' => (string) Str::uuid()];
        $messageId = $this->postJson('/api/conversations/'.$id.'/messages', $input)->assertCreated()->json('message.id');
        $this->postJson('/api/conversations/'.$id.'/messages', array_replace($input, ['body' => 'Distinto']))
            ->assertOk()->assertJsonPath('message.id', $messageId)->assertJsonPath('message.body', 'Hola');
        $this->assertDatabaseCount('messages', 1);
        $this->actingAs($bruno)->postJson('/api/conversations/'.$id.'/messages', $input)->assertCreated();
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_history_is_bounded_ordered_and_supports_older_and_incremental_messages(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $id = $this->startChat($ana, $bruno);
        for ($index = 1; $index <= 105; $index++) {
            Message::query()->create(['conversation_id' => $id, 'sender_id' => $ana->id, 'body' => 'Mensaje '.$index, 'client_id' => (string) Str::uuid()]);
        }
        $this->getJson('/api/conversations/'.$id.'/messages')->assertOk()->assertJsonCount(50, 'items')
            ->assertJsonPath('items.0.body', 'Mensaje 56')->assertJsonPath('items.49.body', 'Mensaje 105')->assertJsonPath('has_more', true)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/conversations/'.$id.'/messages?before_id=56')->assertOk()->assertJsonCount(50, 'items')
            ->assertJsonPath('items.0.body', 'Mensaje 6')->assertJsonPath('items.49.body', 'Mensaje 55')->assertJsonPath('has_more', true);
        $this->getJson('/api/conversations/'.$id.'/messages?before_id=6')->assertOk()->assertJsonCount(5, 'items')->assertJsonPath('has_more', false);
        $this->getJson('/api/conversations/'.$id.'/messages?after_id=100')->assertOk()->assertJsonCount(5, 'items')->assertJsonPath('items.0.body', 'Mensaje 101');
        $this->getJson('/api/conversations/'.$id.'/messages?after_id=105')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson('/api/conversations/'.$id.'/messages?before_id=2&after_id=1')->assertUnprocessable();
        $this->getJson('/api/conversations/'.$id.'/messages?after_id=-1')->assertUnprocessable();
    }

    public function test_inactive_accounts_cannot_start_or_receive_messages_but_existing_history_is_preserved(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $id = $this->startChat($ana, $bruno);
        $this->send($id);
        $bruno->forceFill(['is_active' => false])->save();
        $this->postJson('/api/conversations', ['user_id' => $bruno->id])->assertNotFound();
        $this->postJson('/api/conversations/'.$id.'/messages', ['body' => 'Hola', 'client_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->getJson('/api/conversations/'.$id.'/messages')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('conversation.person.is_active', false);
        $this->actingAs($bruno)->getJson('/api/conversations')->assertUnauthorized();
    }

    public function test_conversations_are_paginated_and_recent_activity_moves_them_to_the_top(): void
    {
        $ana = User::factory()->create();
        $others = User::factory()->count(21)->create();
        foreach ($others as $person) {
            Conversation::query()->create(['user_low_id' => $ana->id, 'user_high_id' => $person->id]);
        }
        $first = Conversation::query()->first();
        $this->travel(2)->seconds();
        $this->actingAs($ana);
        $this->send($first->id);
        $this->getJson('/api/conversations')->assertOk()->assertJsonCount(20, 'items')->assertJsonPath('last_page', 2)->assertJsonPath('items.0.id', $first->id);
        $this->getJson('/api/conversations?page=2')->assertOk()->assertJsonCount(1, 'items');
        $this->getJson('/api/conversations?page=0')->assertUnprocessable();
    }

    public function test_storage_failure_does_not_leave_a_message_or_reorder_the_conversation(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $id = $this->startChat($ana, $bruno);
        $before = Conversation::query()->findOrFail($id)->updated_at->toISOString();
        $this->travel(2)->seconds();
        Message::creating(fn () => throw new RuntimeException('Storage unavailable'));
        try {
            $this->postJson('/api/conversations/'.$id.'/messages', ['body' => 'Hola', 'client_id' => (string) Str::uuid()])->assertStatus(500);
            $this->assertDatabaseCount('messages', 0);
            $this->assertSame($before, Conversation::query()->findOrFail($id)->updated_at->toISOString());
        } finally {
            Message::flushEventListeners();
        }
    }

    public function test_guests_cannot_read_or_send_messages(): void
    {
        $this->getJson('/api/conversations')->assertUnauthorized();
        $this->postJson('/api/conversations', ['user_id' => 1])->assertUnauthorized();
        $this->getJson('/api/conversations/1/messages')->assertUnauthorized();
        $this->postJson('/api/conversations/1/messages', ['body' => 'Hola'])->assertUnauthorized();
    }
}
