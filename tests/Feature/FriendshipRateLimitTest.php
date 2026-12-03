<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FriendshipRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_reading_circle_and_searching_do_not_consume_friendship_send_limit(): void
    {
        Notification::fake();
        $sender = User::factory()->create();
        $this->actingAs($sender);

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->getJson('/api/users/search?q=Persona')->assertOk();
            $this->getJson('/api/circle/requests-summary')->assertOk();
        }
        $this->getJson('/api/circle')->assertOk();
        $this->getJson('/api/friendships?direction=incoming')->assertOk();
        $this->getJson('/api/friendships?direction=outgoing')->assertOk();
        $this->getJson('/api/book-requests?direction=incoming')->assertOk();
        $this->getJson('/api/book-requests?direction=outgoing')->assertOk();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $recipient = User::factory()->create();
            $this->postJson('/api/friendships', ['user_id' => $recipient->id])->assertCreated();
        }
        $recipient = User::factory()->create();
        $this->postJson('/api/friendships', ['user_id' => $recipient->id])
            ->assertTooManyRequests()->assertHeader('Retry-After');
        $this->getJson('/api/users/search?q=Persona')->assertOk();
        $this->assertDatabaseCount('friendships', 10);

        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/api/friendships', ['user_id' => $recipient->id])->assertCreated();
    }

    public function test_public_catalog_reads_do_not_use_password_recovery_limit(): void
    {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $this->getJson('/api/public/gifts')->assertOk();
        }
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/forgot-password', ['email' => 'nadie@example.com'])->assertOk();
        }
        $this->postJson('/api/forgot-password', ['email' => 'nadie@example.com'])->assertTooManyRequests();
    }
}
