<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RejectedFriendshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_requests_are_visible_only_to_participants(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $stranger = User::factory()->create();

        $id = $this->actingAs($sender)
            ->postJson('/api/friendships', ['user_id' => $recipient->id])
            ->assertCreated()->json('id');

        $this->actingAs($recipient)
            ->patchJson("/api/friendships/{$id}/reject")->assertOk();

        foreach ([
            [$sender, 'outgoing', $recipient],
            [$recipient, 'incoming', $sender],
        ] as [$viewer, $direction, $person]) {
            $this->actingAs($viewer)
                ->getJson("/api/friendships?direction={$direction}&status=rejected")
                ->assertOk()->assertJsonCount(1, 'items')
                ->assertJsonPath('items.0.id', $id)
                ->assertJsonPath('items.0.status', 'rejected')
                ->assertJsonPath('items.0.direction', $direction)
                ->assertJsonPath('items.0.person.id', $person->id);

            $this->getJson("/api/friendships?direction={$direction}")
                ->assertOk()->assertJsonCount(0, 'items');
        }

        foreach (['incoming', 'outgoing'] as $direction) {
            $this->actingAs($stranger)
                ->getJson("/api/friendships?direction={$direction}&status=rejected")
                ->assertOk()->assertJsonCount(0, 'items');
        }

        $this->getJson('/api/friendships?status=invalid')
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }
}