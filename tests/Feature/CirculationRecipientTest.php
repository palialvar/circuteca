<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirculationRecipientTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivated_recipient_is_rejected_without_changing_the_copy(): void
    {
        $owner = User::factory()->create();
        $recipient = User::factory()->create(['is_active' => false]);

        Friendship::create([
            'user_low_id' => min($owner->id, $recipient->id),
            'user_high_id' => max($owner->id, $recipient->id),
            'requested_by_id' => $owner->id,
            'status' => 'accepted',
        ]);

        $book = Book::create([
            'identity_key' => 'manual:inactive-recipient',
            'title' => 'Ejemplar que conserva su disponibilidad',
            'authors' => [],
        ]);

        $item = LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'read',
            'availability_status' => 'available_for_loan_and_gift',
        ]);

        $this->actingAs($owner);

        foreach (['loan', 'gift'] as $type) {
            $this->postJson("/api/library/{$item->id}/circulations", [
                'type' => $type,
                'recipient_type' => 'circle',
                'recipient_user_id' => $recipient->id,
                'started_on' => now()->toDateString(),
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('recipient_user_id');
        }

        $this->assertSame('available_for_loan_and_gift', $item->fresh()->availability_status);
        $this->assertDatabaseCount('circulations', 0);
        $this->assertDatabaseCount('activities', 0);

        $recipient->forceFill(['is_active' => true])->save();

        $this->postJson("/api/library/{$item->id}/circulations", [
            'type' => 'loan',
            'recipient_type' => 'circle',
            'recipient_user_id' => $recipient->id,
            'started_on' => now()->toDateString(),
        ])->assertCreated()
            ->assertJsonPath('movement.recipient_user_id', $recipient->id);
    }

    public function test_registered_recipient_requires_an_accepted_relationship(): void
    {
        $owner = User::factory()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();
        $originalName = $friend->name;

        $book = Book::create([
            'identity_key' => 'google:recipient-test',
            'google_volume_id' => 'recipient-test',
            'title' => 'Libro de prueba',
            'authors' => ['Autora'],
            'source_url' => 'https://example.com/libro',
        ]);

        $item = LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'reading',
            'availability_status' => 'not_offered',
        ]);

        $friendship = Friendship::create([
            'user_low_id' => min($owner->id, $friend->id),
            'user_high_id' => max($owner->id, $friend->id),
            'requested_by_id' => $owner->id,
            'status' => 'pending',
        ]);

        $input = [
            'type' => 'loan',
            'recipient_type' => 'circle',
            'recipient_user_id' => $friend->id,
            'started_on' => now()->toDateString(),
        ];

        $this->actingAs($owner);

        foreach (['pending', 'rejected'] as $status) {
            $friendship->update(['status' => $status]);

            $this->postJson(
                "/api/library/{$item->id}/circulations",
                $input
            )->assertUnprocessable()
                ->assertJsonValidationErrors('recipient_user_id');
        }

        foreach ([$stranger->id, $owner->id] as $recipientId) {
            $this->postJson("/api/library/{$item->id}/circulations", [
                ...$input,
                'recipient_user_id' => $recipientId,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('recipient_user_id');
        }

        $this->assertDatabaseCount('circulations', 0);
        $this->assertDatabaseCount('activities', 0);
        $this->assertSame('not_offered', $item->fresh()->availability_status);

        $friendship->update(['status' => 'accepted']);

        $id = $this->postJson(
            "/api/library/{$item->id}/circulations",
            $input
        )->assertCreated()
            ->assertJsonPath('movement.recipient_user_id', $friend->id)
            ->assertJsonPath('movement.recipient_name', $originalName)
            ->json('movement.id');

        $friend->update(['name' => 'Nombre actualizado']);

        $this->getJson("/api/library/{$item->id}/circulations")
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.recipient_name', $originalName)
            ->assertJsonMissingPath('items.0.email');

        $this->actingAs($friend)
            ->getJson("/api/library/{$item->id}")
            ->assertForbidden();

        $this->getJson("/api/library/{$item->id}/circulations")
            ->assertForbidden();

        $this->patchJson("/api/circulations/{$id}/complete", [
            'completed_on' => now()->toDateString(),
        ])->assertForbidden();

        $this->postJson(
            "/api/library/{$item->id}/circulations",
            $input
        )->assertForbidden();

        $this->assertDatabaseHas('circulations', [
            'id' => $id,
            'user_id' => $owner->id,
            'status' => 'loaned',
            'recipient_name' => $originalName,
        ]);
        $this->assertSame(1, $owner->activities()->count());
    }
}
