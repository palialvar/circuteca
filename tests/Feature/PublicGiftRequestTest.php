<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Book;
use App\Models\BookRequest;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PublicGiftRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_identifies_only_the_viewers_own_active_gift_request(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $other = User::factory()->create();
        $item = $this->createItem($owner);
        $id = $this->requestGift($reader, $item);
        $this->getJson('/api/public/gifts')->assertOk()
            ->assertJsonPath('items.0.requested_by_viewer', true)
            ->assertJsonPath('items.0.is_reserved', true);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk()
            ->assertJsonPath('item.requested_by_viewer', true);
        $this->actingAs($other)->getJson('/api/public/gifts')->assertOk()
            ->assertJsonPath('items.0.requested_by_viewer', false)
            ->assertJsonMissingPath('items.0.requester_id');
        $this->actingAs($owner)->patchJson('/api/book-requests/'.$id, ['action' => 'accept'])->assertOk();
        $this->actingAs($reader)->getJson('/api/public/gifts')->assertOk()
            ->assertJsonPath('items.0.requested_by_viewer', true);
        $this->patchJson('/api/book-requests/'.$id, ['action' => 'cancel'])->assertOk();
        $this->getJson('/api/public/gifts')->assertOk()
            ->assertJsonPath('items.0.requested_by_viewer', false)
            ->assertJsonPath('items.0.is_reserved', false);
        auth()->forgetGuards();
        $this->getJson('/api/public/gifts')->assertOk()
            ->assertJsonMissingPath('items.0.requested_by_viewer');
    }

    private function createItem(
        User $owner,
        string $availability = 'available_for_gift'
    ): LibraryItem {
        $identifier = (string) Str::uuid();

        $book = Book::create([
            'identity_key' => 'test:'.$identifier,
            'google_volume_id' => $identifier,
            'title' => 'Libro para regalar',
            'authors' => ['Autora de prueba'],
            'source_url' => 'https://books.google.com/',
        ]);

        return LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'read',
            'availability_status' => $availability,
        ]);
    }

    private function requestGift(User $reader, LibraryItem $item): int
    {
        return $this->actingAs($reader)
            ->postJson('/api/library/'.$item->id.'/requests', [
                'type' => 'gift',
            ])
            ->assertCreated()
            ->assertJsonPath('request.status', 'pending')
            ->json('request.id');
    }

    public function test_people_outside_the_circle_can_request_reserve_and_receive_a_gift(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->createItem($owner);
        $id = $this->requestGift($reader, $item);

        $this->assertSame('reserved', $item->fresh()->availability_status);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk()->assertJsonPath('item.is_reserved', true);

        $this->actingAs($owner)
            ->getJson('/api/book-requests')
            ->assertOk()
            ->assertJsonPath('items.0.id', $id)
            ->assertJsonPath('items.0.person.id', $reader->id);

        $this->patchJson('/api/book-requests/'.$id, [
            'action' => 'accept',
        ])->assertOk();

        $this->assertSame('reserved', $item->fresh()->availability_status);
        $this->assertDatabaseCount('circulations', 0);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk()->assertJsonPath('item.is_reserved', true);

        $movementId = $this->postJson(
            '/api/book-requests/'.$id.'/deliver',
            ['started_on' => now(config('circulation.timezone'))->toDateString()]
        )
            ->assertOk()
            ->assertJsonPath('movement.type', 'gift')
            ->assertJsonPath('movement.status', 'delivered')
            ->assertJsonPath('movement.recipient_user_id', $reader->id)
            ->json('movement.id');

        $this->assertDatabaseHas('book_requests', [
            'id' => $id,
            'status' => 'fulfilled',
            'circulation_id' => $movementId,
        ]);
        $this->assertSame('gifted', $item->fresh()->availability_status);
        $this->assertDatabaseCount('friendships', 0);

        $this->getJson('/api/public/gifts')->assertOk()->assertJsonCount(0, 'items');

        $this->actingAs($reader)
            ->getJson('/api/circle/'.$owner->id.'/profile')
            ->assertForbidden();
        $this->getJson('/api/circle/'.$owner->id.'/wishlist')->assertForbidden();
        $this->getJson('/api/library/'.$item->id)->assertForbidden();
    }

    public function test_public_gifts_do_not_remove_authentication_or_loan_restrictions(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->createItem($owner);

        $this->postJson('/api/library/'.$item->id.'/requests', [
            'type' => 'gift',
        ])->assertUnauthorized();

        $this->actingAs($owner)
            ->postJson('/api/library/'.$item->id.'/requests', [
                'type' => 'gift',
            ])
            ->assertForbidden();

        $loan = $this->createItem($owner, 'available_for_loan');
        $this->actingAs($reader)
            ->postJson('/api/library/'.$loan->id.'/requests', [
                'type' => 'loan',
            ])
            ->assertForbidden();

        $private = $this->createItem($owner, 'not_offered');
        $this->postJson('/api/library/'.$private->id.'/requests', [
            'type' => 'gift',
        ])->assertConflict();

        // El alta manual no puede simular una reserva aceptada.
        $this->actingAs($owner)
            ->postJson('/api/library/'.$item->id.'/circulations', [
                'type' => 'gift',
                'recipient_type' => 'circle',
                'recipient_user_id' => $reader->id,
                'started_on' => now(config('circulation.timezone'))->toDateString(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('recipient_user_id');

        $this->assertDatabaseCount('book_requests', 0);
        $this->assertDatabaseCount('circulations', 0);
    }

    public function test_duplicate_requests_are_blocked_and_cancellation_restores_publication(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $otherReader = User::factory()->create();
        $item = $this->createItem($owner);
        $id = $this->requestGift($reader, $item);

        $this->postJson('/api/library/'.$item->id.'/requests', [
            'type' => 'gift',
        ])->assertConflict();

        $this->actingAs($otherReader)->postJson('/api/library/'.$item->id.'/requests', [
            'type' => 'gift',
        ])->assertConflict();
        $this->patchJson('/api/book-requests/'.$id, [
            'action' => 'accept',
        ])->assertForbidden();

        $this->actingAs($owner)
            ->patchJson('/api/book-requests/'.$id, [
                'action' => 'accept',
            ])
            ->assertOk();

        $this->assertDatabaseCount('book_requests', 1);
        $this->assertSame(1, BookRequest::where('status', 'reserved')->count());

        $this->actingAs($reader)
            ->patchJson('/api/book-requests/'.$id, [
                'action' => 'cancel',
            ])
            ->assertOk();

        $this->assertSame('available_for_gift', $item->fresh()->availability_status);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk();
        $this->assertDatabaseCount('circulations', 0);
    }

    public function test_pending_gift_holds_the_copy_and_rejection_or_cancellation_releases_it(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->createItem($owner, 'available_for_loan_and_gift');

        foreach (['reject', 'cancel'] as $action) {
            $id = $this->requestGift($reader, $item);
            $this->assertSame('reserved', $item->fresh()->availability_status);
            $this->getJson('/api/public/gifts')->assertOk()
                ->assertJsonPath('items.0.is_reserved', true);

            $this->actingAs($owner)->patchJson('/api/library/'.$item->id, [
                'availability_status' => 'not_offered',
            ])->assertConflict();
            $this->deleteJson('/api/library/'.$item->id)->assertConflict();
            $this->postJson('/api/book-requests/'.$id.'/deliver', [
                'started_on' => now(config('circulation.timezone'))->toDateString(),
            ])->assertConflict();

            $this->actingAs($action === 'reject' ? $owner : $reader)
                ->patchJson('/api/book-requests/'.$id, ['action' => $action])->assertOk();
            $this->assertSame('available_for_loan_and_gift', $item->fresh()->availability_status);
            $this->getJson('/api/public/gifts/'.$item->id)->assertOk()
                ->assertJsonPath('item.is_reserved', false);
        }
    }

    public function test_failed_delivery_preserves_the_reservation_and_creates_no_partial_movement(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->createItem($owner);
        $id = $this->requestGift($reader, $item);

        $this->actingAs($owner)
            ->patchJson('/api/book-requests/'.$id, [
                'action' => 'accept',
            ])
            ->assertOk();

        $activityCount = Activity::count();
        $event = 'eloquent.creating: '.Activity::class;

        Event::listen($event, function (Activity $activity): void {
            if ($activity->type === 'circulation.gift_delivered') {
                throw new RuntimeException('Fallo simulado al registrar la entrega.');
            }
        });

        try {
            $this->postJson(
                '/api/book-requests/'.$id.'/deliver',
                ['started_on' => now(config('circulation.timezone'))->toDateString()]
            )->assertStatus(500);
        } finally {
            Event::forget($event);
        }

        $this->assertSame('reserved', $item->fresh()->availability_status);
        $this->assertDatabaseHas('book_requests', [
            'id' => $id,
            'status' => 'reserved',
            'circulation_id' => null,
        ]);
        $this->assertDatabaseCount('circulations', 0);
        $this->assertSame($activityCount, Activity::count());

        $this->postJson(
            '/api/book-requests/'.$id.'/deliver',
            ['started_on' => now(config('circulation.timezone'))->toDateString()]
        )
            ->assertOk()
            ->assertJsonPath('movement.status', 'delivered');
    }
}
