<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Book;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class CombinedAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function createItem(User $owner): LibraryItem
    {
        $identifier = (string) Str::uuid();

        $book = Book::create([
            'identity_key' => 'test:'.$identifier,
            'google_volume_id' => $identifier,
            'title' => 'Libro con ambas ofertas',
            'authors' => ['Autora'],
            'source_url' => 'https://books.google.com/',
        ]);

        return LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'reading',
            'availability_status' => 'available_for_loan_and_gift',
        ]);
    }

    private function connect(User $first, User $second): void
    {
        Friendship::create([
            'user_low_id' => min($first->id, $second->id),
            'user_high_id' => max($first->id, $second->id),
            'requested_by_id' => $first->id,
            'status' => 'accepted',
        ]);
    }

    private function requestBook(User $reader, LibraryItem $item, string $type): int
    {
        return $this->actingAs($reader)
            ->postJson('/api/library/'.$item->id.'/requests', ['type' => $type])
            ->assertCreated()
            ->json('request.id');
    }

    public function test_combined_offer_appears_in_public_catalog_both_circle_filters_and_statistics(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->createItem($owner);

        $this->getJson('/api/public/gifts')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $item->id);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk();

        $this->actingAs($reader);

        foreach (['all', 'available_for_loan', 'available_for_gift'] as $filter) {
            $this->getJson('/api/circle/'.$owner->id.'/books?availability='.$filter)
                ->assertOk()
                ->assertJsonCount(1, 'items')
                ->assertJsonPath('items.0.id', $item->id);
        }

        $this->actingAs($owner)->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('statistics.available_for_gift_total', 1);
    }

    public function test_each_offer_can_be_changed_without_losing_the_other(): void
    {
        $owner = User::factory()->create();
        $item = $this->createItem($owner);
        $this->actingAs($owner);

        foreach ([
            'available_for_loan',
            'available_for_loan_and_gift',
            'available_for_gift',
            'available_for_loan_and_gift',
            'available_for_loan',
        ] as $status) {
            $this->patchJson('/api/library/'.$item->id, ['availability_status' => $status])
                ->assertOk()
                ->assertJsonPath('availability_status', $status);

            $this->assertSame($status, $item->fresh()->availability_status);
            $publicResponse = $this->getJson('/api/public/gifts/'.$item->id);

            if (in_array($status, LibraryItem::GIFT_AVAILABILITY_STATUSES, true)) {
                $publicResponse->assertOk();
            } else {
                $publicResponse->assertNotFound();
            }
        }
    }

    public function test_pending_gift_requests_survive_loan_offer_changes_but_prevent_gift_withdrawal(): void
    {
        $owner = User::factory()->create();
        $friend = User::factory()->create();
        $giftReader = User::factory()->create();
        $this->connect($owner, $friend);
        $item = $this->createItem($owner);

        $giftId = $this->requestBook($giftReader, $item, 'gift');
        $loanId = $this->requestBook($friend, $item, 'loan');

        $this->actingAs($owner)->patchJson('/api/library/'.$item->id, [
            'availability_status' => 'available_for_gift',
        ])->assertOk();

        $this->assertDatabaseHas('book_requests', ['id' => $giftId, 'status' => 'pending']);
        $this->assertDatabaseHas('book_requests', ['id' => $loanId, 'status' => 'unavailable']);

        $this->patchJson('/api/library/'.$item->id, [
            'availability_status' => 'available_for_loan_and_gift',
        ])->assertOk();

        $this->assertDatabaseHas('book_requests', ['id' => $giftId, 'status' => 'pending']);

        $this->patchJson('/api/library/'.$item->id, [
            'availability_status' => 'available_for_loan',
        ])->assertConflict();
        $this->deleteJson('/api/library/'.$item->id)->assertConflict();
        $this->patchJson('/api/library/'.$item->id, ['reading_status' => 'read'])->assertOk();

        $this->assertSame('available_for_loan_and_gift', $item->fresh()->availability_status);
    }

    public function test_reserved_loan_blocks_both_offers_and_return_restores_them(): void
    {
        $owner = User::factory()->create();
        $friend = User::factory()->create();
        $giftReader = User::factory()->create();
        $this->connect($owner, $friend);
        $item = $this->createItem($owner);

        $loanId = $this->requestBook($friend, $item, 'loan');
        $giftId = $this->requestBook($giftReader, $item, 'gift');

        $this->actingAs($owner)->patchJson('/api/book-requests/'.$loanId, ['action' => 'accept'])
            ->assertOk();

        $this->assertDatabaseHas('book_requests', ['id' => $giftId, 'status' => 'unavailable']);
        $this->getJson('/api/public/gifts/'.$item->id)->assertNotFound();
        $this->patchJson('/api/library/'.$item->id, [
            'availability_status' => 'available_for_gift',
        ])->assertConflict();

        $movementId = $this->postJson('/api/book-requests/'.$loanId.'/deliver', [
            'started_on' => now(config('circulation.timezone'))->toDateString(),
        ])
            ->assertOk()
            ->assertJsonPath('movement.previous_availability', 'available_for_loan_and_gift')
            ->json('movement.id');

        $this->assertSame('loaned', $item->fresh()->availability_status);

        $this->patchJson('/api/circulations/'.$movementId.'/complete', [
            'completed_on' => now(config('circulation.timezone'))->toDateString(),
        ])->assertOk();

        $this->assertSame('available_for_loan_and_gift', $item->fresh()->availability_status);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk();
    }

    public function test_gift_reservation_can_restore_both_offers_or_complete_delivery(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->createItem($owner);
        $id = $this->requestBook($reader, $item, 'gift');

        $this->actingAs($owner)->patchJson('/api/book-requests/'.$id, ['action' => 'accept'])
            ->assertOk();
        $this->patchJson('/api/book-requests/'.$id, ['action' => 'cancel'])->assertOk();

        $this->assertSame('available_for_loan_and_gift', $item->fresh()->availability_status);
        $this->assertSame($id, $this->requestBook($reader, $item, 'gift'));

        $this->actingAs($owner)->patchJson('/api/book-requests/'.$id, ['action' => 'accept'])
            ->assertOk();
        $this->postJson('/api/book-requests/'.$id.'/deliver', [
            'started_on' => now(config('circulation.timezone'))->toDateString(),
        ])->assertOk()->assertJsonPath('movement.status', 'delivered');

        $this->assertSame('gifted', $item->fresh()->availability_status);
        $this->getJson('/api/public/gifts/'.$item->id)->assertNotFound();
    }

    public function test_failed_offer_update_preserves_the_item_and_pending_requests(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->createItem($owner);
        $loanId = $this->requestBook($reader, $item, 'loan');

        $activityCount = Activity::count();
        $event = 'eloquent.creating: '.Activity::class;

        Event::listen($event, function (): void {
            throw new RuntimeException('Fallo simulado al actualizar las ofertas.');
        });

        try {
            $this->actingAs($owner)->patchJson('/api/library/'.$item->id, [
                'availability_status' => 'available_for_gift',
            ])->assertStatus(500);
        } finally {
            Event::forget($event);
        }

        $this->assertSame('available_for_loan_and_gift', $item->fresh()->availability_status);
        $this->assertDatabaseHas('book_requests', ['id' => $loanId, 'status' => 'pending']);
        $this->assertSame($activityCount, Activity::count());

        $this->patchJson('/api/library/'.$item->id, [
            'availability_status' => 'available_for_gift',
        ])->assertOk();

        $this->assertDatabaseHas('book_requests', ['id' => $loanId, 'status' => 'unavailable']);
    }
}
