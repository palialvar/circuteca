<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateCirculationRecipientTest extends TestCase
{
    use RefreshDatabase;

    private function loan(User $owner): Circulation
    {
        $book = Book::create(['identity_key' => 'manual:recipient-edit', 'title' => 'Libro', 'authors' => []]);
        $item = LibraryItem::create(['user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'read', 'availability_status' => 'loaned']);

        return Circulation::create(['user_id' => $owner->id, 'library_item_id' => $item->id,
            'book_id' => $book->id, 'book_title' => $book->title, 'type' => 'loan',
            'status' => 'loaned', 'recipient_name' => 'Amiga externa',
            'previous_availability' => 'available_for_loan', 'started_on' => now()->subDay()->toDateString()])->refresh();
    }

    private function friend(User $owner): User
    {
        $friend = User::factory()->create();
        Friendship::create(['user_low_id' => min($owner->id, $friend->id),
            'user_high_id' => max($owner->id, $friend->id),
            'requested_by_id' => $owner->id, 'status' => 'accepted']);
        return $friend;
    }

    public function test_owner_links_external_loan_preserving_dates_copy_and_status(): void
    {
        $owner = User::factory()->create();
        $loan = $this->loan($owner);
        $friend = $this->friend($owner);
        $before = $loan->getAttributes();
        $copyBefore = $loan->libraryItem->getAttributes();

        $this->actingAs($owner)->patchJson("/api/circulations/{$loan->id}/recipient", [
            'recipient_type' => 'circle', 'recipient_user_id' => $friend->id,
            'status' => 'returned', 'started_on' => '2000-01-01', 'user_id' => $friend->id,
        ])->assertOk()->assertJsonPath('movement.recipient_user_id', $friend->id)
            ->assertJsonPath('movement.recipient_name', $friend->name);
        foreach (['id', 'user_id', 'library_item_id', 'book_id', 'type', 'status', 'started_on', 'completed_on', 'previous_availability'] as $field) {
            $this->assertSame($before[$field] ?? null, $loan->fresh()->getAttributes()[$field] ?? null);
        }
        $this->assertSame($copyBefore, $loan->libraryItem->fresh()->getAttributes());
        $this->getJson('/api/library/'.$loan->library_item_id)->assertOk()
            ->assertJsonPath('active_circulation.recipient_user_id', $friend->id);
        $this->assertDatabaseCount('circulations', 1);
        $this->assertDatabaseCount('activities', 1);

        $this->patchJson("/api/circulations/{$loan->id}/recipient", [
            'recipient_type' => 'external', 'recipient_name' => 'Nombre corregido',
        ])->assertOk()->assertJsonPath('movement.recipient_user_id', null)
            ->assertJsonPath('movement.recipient_name', 'Nombre corregido');
    }

    public function test_invalid_or_unauthorized_recipient_preserves_the_loan(): void
    {
        $owner = User::factory()->create();
        $loan = $this->loan($owner);
        $stranger = User::factory()->create();
        $friend = $this->friend($owner);
        $friend->forceFill(['is_active' => false])->save();
        $before = $loan->getAttributes();
        $this->actingAs($owner);
        foreach ([[], ['recipient_type' => 'external', 'recipient_name' => ' '],
            ['recipient_type' => 'circle', 'recipient_user_id' => $owner->id],
            ['recipient_type' => 'circle', 'recipient_user_id' => $stranger->id],
            ['recipient_type' => 'circle', 'recipient_user_id' => $friend->id],
            ['recipient_type' => 'circle', 'recipient_user_id' => $stranger->id, 'recipient_name' => 'Otro'],
        ] as $input) {
            $this->patchJson("/api/circulations/{$loan->id}/recipient", $input)->assertUnprocessable();
            $this->assertSame($before, $loan->fresh()->getAttributes());
        }
        $this->actingAs($stranger)->patchJson("/api/circulations/{$loan->id}/recipient", [
            'recipient_type' => 'external', 'recipient_name' => 'Intruso',
        ])->assertForbidden();
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_closed_movements_and_request_based_loans_cannot_change_recipient(): void
    {
        $owner = User::factory()->create();
        $loan = $this->loan($owner);
        $this->actingAs($owner);
        $url = "/api/circulations/{$loan->id}/recipient";
        $input = ['recipient_type' => 'external', 'recipient_name' => 'Otra persona'];
        $loan->update(['status' => 'returned']);
        $this->patchJson($url, $input)->assertConflict();
        $loan->update(['type' => 'gift', 'status' => 'pending_delivery']);
        $this->patchJson($url, $input)->assertConflict();
        $loan->update(['type' => 'loan', 'status' => 'loaned']);
        $requester = User::factory()->create();
        BookRequest::create(['library_item_id' => $loan->library_item_id, 'owner_id' => $owner->id,
            'requester_id' => $requester->id, 'type' => 'loan', 'status' => 'fulfilled', 'circulation_id' => $loan->id]);
        $this->patchJson($url, $input)->assertConflict();
        $this->assertSame('Amiga externa', $loan->fresh()->recipient_name);
    }

    public function test_guest_is_rejected(): void
    {
        $loan = $this->loan(User::factory()->create());
        $this->patchJson("/api/circulations/{$loan->id}/recipient", [
            'recipient_type' => 'external', 'recipient_name' => 'Otra persona',
        ])->assertUnauthorized();
    }

    public function test_failure_recording_activity_rolls_back_recipient_changes(): void
    {
        $owner = User::factory()->create();
        $loan = $this->loan($owner);
        $before = $loan->getAttributes();
        $this->mock(ActivityRecorder::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Fallo simulado'));
        $this->actingAs($owner)->patchJson("/api/circulations/{$loan->id}/recipient", [
            'recipient_type' => 'external', 'recipient_name' => 'Otra persona',
        ])->assertStatus(500);
        $this->assertSame($before, $loan->fresh()->getAttributes());
    }
}
