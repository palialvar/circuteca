<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reporting_opens_the_configured_admin_chat_once_without_exposing_the_email_or_sending_a_message(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['email' => 'circuteca@gmail.com', 'is_admin' => true]);
        $other = User::factory()->create(['is_admin' => true]);
        $response = $this->actingAs($user)->postJson('/api/conversations/support', ['user_id' => $other->id])
            ->assertCreated()->assertJsonPath('conversation.person.id', $admin->id)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString($admin->email, $response->getContent());
        $this->postJson('/api/conversations/support')->assertOk()
            ->assertJsonPath('conversation.id', $response->json('conversation.id'));
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('friendships', 0);
    }

    public function test_missing_inactive_or_non_admin_accounts_are_not_used_as_support(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/conversations/support')->assertUnprocessable();
        $admin = User::factory()->create(['email' => 'circuteca@gmail.com', 'is_admin' => false]);
        $this->postJson('/api/conversations/support')->assertUnprocessable();
        $admin->forceFill(['is_admin' => true, 'is_active' => false])->save();
        $this->postJson('/api/conversations/support')->assertUnprocessable();
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_support_cannot_chat_with_itself_and_guests_cannot_open_reports(): void
    {
        $admin = User::factory()->create(['email' => 'circuteca@gmail.com', 'is_admin' => true]);
        $this->postJson('/api/conversations/support')->assertUnauthorized();
        $this->actingAs($admin)->postJson('/api/conversations/support')->assertUnprocessable();
        $this->assertDatabaseCount('conversations', 0);
    }
}
