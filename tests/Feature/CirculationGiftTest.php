<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirculationGiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_gift_is_reserved_delivered_and_preserved_in_history(): void
    {
        $owner = User::factory()->create();

        $book = Book::create([
            'identity_key' => 'google:gift-test',
            'google_volume_id' => 'gift-test',
            'title' => 'Libro para regalar',
            'authors' => ['Autora'],
            'source_url' => 'https://example.com/libro',
        ]);

        $item = LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'read',
            'availability_status' => 'available_for_gift',
        ]);

        $input = [
            'type' => 'gift',
            'recipient_type' => 'external',
            'recipient_name' => 'Persona destinataria',
            'started_on' => now()->subDay()->toDateString(),
        ];

        $id = $this->actingAs($owner)->postJson(
            "/api/library/{$item->id}/circulations",
            $input
        )->assertCreated()
            ->assertJsonPath('movement.status', 'pending_delivery')
            ->json('movement.id');

        $this->getJson("/api/library/{$item->id}")
            ->assertOk()
            ->assertJsonPath('availability_status', 'gift_pending')
            ->assertJsonPath('active_circulation.id', $id);

        $this->postJson("/api/library/{$item->id}/circulations", [
            ...$input,
            'type' => 'loan',
        ])->assertConflict();

        $this->deleteJson("/api/library/{$item->id}")->assertConflict();

        $this->patchJson("/api/circulations/{$id}/complete", [
            'completed_on' => now()->toDateString(),
        ])->assertOk()
            ->assertJsonPath('movement.status', 'delivered');

        $this->getJson("/api/library/{$item->id}")
            ->assertOk()
            ->assertJsonPath('availability_status', 'gifted')
            ->assertJsonPath('active_circulation', null);

        $this->patchJson("/api/library/{$item->id}", [
            'availability_status' => 'available_for_gift',
        ])->assertConflict();

        $this->postJson(
            "/api/library/{$item->id}/circulations",
            $input
        )->assertConflict();

        $this->assertSame(2, $owner->activities()->count());

        $this->deleteJson("/api/library/{$item->id}")->assertNoContent();

        $this->assertDatabaseHas('circulations', [
            'id' => $id,
            'user_id' => $owner->id,
            'library_item_id' => null,
            'book_title' => 'Libro para regalar',
            'recipient_name' => 'Persona destinataria',
            'status' => 'delivered',
        ]);
    }
}