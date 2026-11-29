<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FriendshipTest extends TestCase
{
    use RefreshDatabase;

    private function sendRequest(User $sender, User $recipient): int
    {
        $response = $this->actingAs($sender)
            ->postJson('/api/friendships', [
                'user_id' => $recipient->id,
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'pending');

        return $response->json('id');
    }

    public function test_search_excludes_self_and_private_information(): void
    {
        $me = User::factory()->create(['name' => 'Ana']);
        $person = User::factory()->create(['name' => 'Ana Perez']);
        User::factory()->create(['name' => 'Bruno']);

        $response = $this->actingAs($me)
            ->getJson('/api/users/search?q=Ana')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $person->id)
            ->assertJsonPath('items.0.name', 'Ana Perez')
            ->assertJsonPath('items.0.friendship', null);

        $this->assertSame(
            ['id', 'name', 'photo_url', 'friendship'],
            array_keys($response->json('items.0'))
        );

        $this->assertStringNotContainsString(
            $person->email,
            $response->getContent()
        );

        $this->getJson('/api/users/search?q=SinCoincidencias')
            ->assertOk()
            ->assertJsonCount(0, 'items');

        $this->getJson('/api/users/search?q=A')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_search_can_select_the_exact_gift_owner_without_private_information(): void
    {
        $me = User::factory()->create();
        User::factory()->count(21)->sequence(fn ($sequence) => ['name' => 'Ana '.$sequence->index])->create();
        $owner = User::factory()->create(['name' => 'Ana']);

        $response = $this->actingAs($me)
            ->getJson('/api/users/search?user_id='.$owner->id)
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.id', $owner->id)
            ->assertJsonPath('items.0.friendship', null);

        $this->assertSame(['id', 'name', 'photo_url', 'friendship'], array_keys($response->json('items.0')));
        $this->assertStringNotContainsString($owner->email, $response->getContent());

        $id = $this->sendRequest($me, $owner);

        $this->getJson('/api/users/search?user_id='.$owner->id)
            ->assertOk()
            ->assertJsonPath('items.0.friendship.id', $id)
            ->assertJsonPath('items.0.friendship.status', 'pending')
            ->assertJsonPath('items.0.friendship.direction', 'outgoing');

        $this->actingAs($owner)->patchJson('/api/friendships/'.$id.'/accept')->assertOk();

        $this->actingAs($me)->getJson('/api/users/search?user_id='.$owner->id)
            ->assertOk()
            ->assertJsonPath('items.0.friendship.status', 'accepted');
    }

    public function test_targeted_search_excludes_self_inactive_and_missing_users_and_validates_input(): void
    {
        $me = User::factory()->create();
        $inactive = User::factory()->create(['is_active' => false]);

        foreach ([$me->id, $inactive->id, 999999] as $id) {
            $this->actingAs($me)->getJson('/api/users/search?user_id='.$id)
                ->assertOk()
                ->assertJsonCount(0, 'items');
        }

        foreach (['0', '-1', 'texto', '1.5'] as $id) {
            $this->getJson('/api/users/search?user_id='.$id)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('user_id');
        }

        $this->getJson('/api/users/search')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_accepting_adds_both_people_to_each_others_circle(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        $id = $this->sendRequest($sender, $recipient);

        $this->getJson('/api/friendships?direction=outgoing')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.person.id', $recipient->id)
            ->assertJsonPath('items.0.direction', 'outgoing');

        $this->getJson('/api/circle')
            ->assertOk()
            ->assertJsonCount(0, 'items');

        $this->actingAs($recipient)
            ->getJson('/api/friendships?direction=incoming')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.person.id', $sender->id);

        $this->patchJson('/api/friendships/'.$id.'/accept')
            ->assertOk()
            ->assertJsonPath('status', 'accepted');

        $this->getJson('/api/circle')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $sender->id);

        $this->actingAs($sender)
            ->getJson('/api/circle')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $recipient->id);

        $this->assertDatabaseCount('friendships', 1);
    }

    public function test_duplicate_inverse_and_self_requests_are_rejected(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        $this->sendRequest($sender, $recipient);

        $this->postJson('/api/friendships', [
            'user_id' => $recipient->id,
        ])->assertConflict();

        $this->actingAs($recipient)
            ->postJson('/api/friendships', [
                'user_id' => $sender->id,
            ])->assertConflict();

        $this->postJson('/api/friendships', [
            'user_id' => $recipient->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');

        $this->postJson('/api/friendships', [
            'user_id' => 999999,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');

        $this->assertDatabaseCount('friendships', 1);

        $this->assertDatabaseHas('friendships', [
            'user_low_id' => min($sender->id, $recipient->id),
            'user_high_id' => max($sender->id, $recipient->id),
            'requested_by_id' => $sender->id,
            'status' => 'pending',
        ]);
    }

    public function test_only_recipient_can_respond(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $stranger = User::factory()->create();

        $id = $this->sendRequest($sender, $recipient);

        foreach ([$sender, $stranger] as $person) {
            $this->actingAs($person)
                ->patchJson('/api/friendships/'.$id.'/accept')
                ->assertForbidden();

            $this->patchJson('/api/friendships/'.$id.'/reject')
                ->assertForbidden();
        }

        $this->getJson('/api/friendships?direction=incoming')
            ->assertOk()
            ->assertJsonCount(0, 'items');

        $this->assertDatabaseHas('friendships', [
            'id' => $id,
            'status' => 'pending',
        ]);
    }

    public function test_rejected_request_can_be_explicitly_sent_again(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        $id = $this->sendRequest($sender, $recipient);

        $this->actingAs($recipient)
            ->patchJson('/api/friendships/'.$id.'/reject')
            ->assertOk()
            ->assertJsonPath('status', 'rejected');

        foreach ([$sender, $recipient] as $person) {
            $this->actingAs($person)
                ->getJson('/api/circle')
                ->assertOk()
                ->assertJsonCount(0, 'items');
        }

        $newId = $this->sendRequest($recipient, $sender);

        $this->assertSame($id, $newId);
        $this->assertDatabaseCount('friendships', 1);

        $this->assertDatabaseHas('friendships', [
            'id' => $id,
            'requested_by_id' => $recipient->id,
            'status' => 'pending',
        ]);

        $this->actingAs($sender)
            ->patchJson('/api/friendships/'.$id.'/accept')
            ->assertOk()
            ->assertJsonPath('status', 'accepted');
    }

    public function test_accepted_relationship_cannot_be_duplicated_or_answered_again(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        $id = $this->sendRequest($sender, $recipient);

        $this->actingAs($recipient)
            ->patchJson('/api/friendships/'.$id.'/accept')
            ->assertOk();

        $this->patchJson('/api/friendships/'.$id.'/reject')
            ->assertConflict();

        $this->postJson('/api/friendships', [
            'user_id' => $sender->id,
        ])->assertConflict();

        $this->assertDatabaseCount('friendships', 1);
        $this->assertDatabaseHas('friendships', [
            'id' => $id,
            'status' => 'accepted',
        ]);
    }

    public function test_guests_cannot_access_circle_endpoints(): void
    {
        $this->getJson('/api/users/search?q=Ana')->assertUnauthorized();
        $this->getJson('/api/users/search?user_id=1')->assertUnauthorized();
        $this->getJson('/api/friendships')->assertUnauthorized();
        $this->getJson('/api/circle')->assertUnauthorized();
        $this->getJson('/api/circle/1/books')->assertUnauthorized();

        $this->postJson('/api/friendships', [
            'user_id' => 1,
        ])->assertUnauthorized();

        $this->patchJson('/api/friendships/1/accept')
            ->assertUnauthorized();

        $this->patchJson('/api/friendships/1/reject')
            ->assertUnauthorized();
    }

    public function test_storage_failure_does_not_leave_a_relationship(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        Friendship::creating(function () {
            throw new \RuntimeException('Fallo simulado de guardado.');
        });

        try {
            $this->actingAs($sender)
                ->postJson('/api/friendships', [
                    'user_id' => $recipient->id,
                ])->assertStatus(500);

            $this->assertDatabaseCount('friendships', 0);
        } finally {
            Friendship::flushEventListeners();
        }
    }
}
