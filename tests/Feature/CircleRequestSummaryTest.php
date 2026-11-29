<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CircleRequestSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function friendship(User $sender, User $recipient, string $status = 'pending'): Friendship
    {
        return Friendship::create([
            'user_low_id' => min($sender->id, $recipient->id),
            'user_high_id' => max($sender->id, $recipient->id),
            'requested_by_id' => $sender->id,
            'status' => $status,
        ]);
    }

    private function bookRequest(User $owner, User $reader, string $type = 'loan', string $status = 'pending'): BookRequest
    {
        $book = Book::create([
            'identity_key' => 'manual:summary-test', 'title' => 'Libro de prueba', 'authors' => ['Autora'],
        ]);
        $item = LibraryItem::create([
            'user_id' => $owner->id, 'book_id' => $book->id, 'reading_status' => 'read',
            'availability_status' => $status === 'reserved' ? 'reserved' : 'available_for_loan_and_gift',
        ]);

        return BookRequest::create([
            'library_item_id' => $item->id, 'owner_id' => $owner->id, 'requester_id' => $reader->id,
            'type' => $type, 'status' => $status,
        ]);
    }

    public function test_guests_cannot_read_the_summary_and_empty_accounts_have_no_indicator(): void
    {
        $this->getJson('/api/circle/requests-summary')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/circle/requests-summary')
            ->assertOk()->assertExactJson(['has_pending_requests' => false]);
    }

    public function test_incoming_friendships_trigger_the_indicator_for_either_recipient_id_position(): void
    {
        $first = User::factory()->create();
        $middle = User::factory()->create();
        $last = User::factory()->create();
        $this->friendship($middle, $first);
        $this->friendship($middle, $last);

        foreach ([$first, $last] as $recipient) {
            $this->actingAs($recipient)->getJson('/api/circle/requests-summary')
                ->assertOk()->assertExactJson(['has_pending_requests' => true]);
        }
        $this->actingAs($middle)->getJson('/api/circle/requests-summary')
            ->assertOk()->assertExactJson(['has_pending_requests' => false]);
    }

    public function test_outgoing_resolved_and_other_peoples_friendships_are_excluded(): void
    {
        $me = User::factory()->create();
        $this->friendship($me, User::factory()->create());
        $this->friendship(User::factory()->create(), $me, 'accepted');
        $this->friendship(User::factory()->create(), $me, 'rejected');
        $this->friendship(User::factory()->create(), User::factory()->create());

        $this->actingAs($me)->getJson('/api/circle/requests-summary')
            ->assertOk()->assertExactJson(['has_pending_requests' => false]);
    }

    public function test_pending_incoming_loans_and_gifts_trigger_the_indicator_without_exposing_details(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();

        foreach (['loan', 'gift'] as $type) {
            $entry = $this->bookRequest($owner, $reader, $type);
            $this->actingAs($owner)->getJson('/api/circle/requests-summary')
                ->assertOk()->assertExactJson(['has_pending_requests' => true])
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->actingAs($reader)->getJson('/api/circle/requests-summary')
                ->assertOk()->assertExactJson(['has_pending_requests' => false]);
            $entry->update(['status' => 'rejected']);
        }
    }

    public function test_outgoing_and_non_pending_book_requests_do_not_trigger_the_indicator(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->bookRequest($other, $me);
        foreach (['reserved', 'rejected', 'cancelled', 'fulfilled', 'unavailable'] as $status) {
            $this->bookRequest($me, $other, 'gift', $status);
        }

        $this->actingAs($me)->getJson('/api/circle/requests-summary')
            ->assertOk()->assertExactJson(['has_pending_requests' => false]);
        $this->getJson('/api/circle/requests-summary?user_id='.$other->id)
            ->assertOk()->assertExactJson(['has_pending_requests' => false]);
    }

    public function test_requests_beyond_the_first_page_are_still_detected(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        for ($i = 0; $i < 21; $i++) {
            $this->bookRequest($owner, $reader, 'loan', 'reserved');
        }
        $this->bookRequest($owner, $reader, 'gift');

        $this->actingAs($owner)->getJson('/api/book-requests?direction=incoming')
            ->assertOk()->assertJsonCount(20, 'items')->assertJsonPath('items.0.status', 'reserved');
        $this->getJson('/api/circle/requests-summary')
            ->assertOk()->assertExactJson(['has_pending_requests' => true]);
    }

    public function test_indicator_stays_until_the_last_received_request_is_resolved(): void
    {
        $owner = User::factory()->create();
        $friend = $this->friendship(User::factory()->create(), $owner);
        $entry = $this->bookRequest($owner, User::factory()->create(), 'gift');
        $this->actingAs($owner)->getJson('/api/circle/requests-summary')
            ->assertOk()->assertJsonPath('has_pending_requests', true);

        $this->patchJson('/api/friendships/'.$friend->id.'/accept')->assertOk();
        $this->getJson('/api/circle/requests-summary')
            ->assertOk()->assertJsonPath('has_pending_requests', true);
        $this->patchJson('/api/book-requests/'.$entry->id, ['action' => 'reject'])->assertOk();
        $this->getJson('/api/circle/requests-summary')
            ->assertOk()->assertJsonPath('has_pending_requests', false);
    }
}
