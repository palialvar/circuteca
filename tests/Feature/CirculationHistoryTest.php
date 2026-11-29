<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Circulation;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirculationHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function createItem(User $owner): LibraryItem
    {
        $book = Book::create([
            'identity_key' => 'google:history-edition',
            'google_volume_id' => 'history-edition',
            'title' => 'Libro de prueba',
            'authors' => ['Autora'],
            'source_url' => 'https://example.com/libro',
        ]);

        return LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'reading',
            'availability_status' => 'not_offered',
        ]);
    }

    private function movement(LibraryItem $item, string $date): Circulation
    {
        return Circulation::create([
            'user_id' => $item->user_id,
            'library_item_id' => $item->id,
            'book_id' => $item->book_id,
            'recipient_name' => 'Persona externa',
            'book_title' => $item->book->title,
            'type' => 'loan',
            'status' => 'returned',
            'previous_availability' => 'not_offered',
            'started_on' => $date,
            'completed_on' => $date,
        ]);
    }

    public function test_history_is_scoped_to_the_copy_and_ordered_by_movement_date_then_id(): void
    {
        $owner = User::factory()->create();
        $item = $this->createItem($owner);
        $this->actingAs($owner);
        $url = "/api/library/{$item->id}/circulations";
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'items');

        $date = now()->subDays(3)->toDateString();
        $ids = [];
        for ($number = 0; $number < 21; $number++) {
            $ids[] = $this->movement($item, $date)->id;
        }
        $older = $this->movement($item, now()->subWeek()->toDateString());
        $this->movement($this->createItem($owner), $date);
        $this->movement($this->createItem(User::factory()->create()), $date);

        $response = $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('total', 22)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(20, 'items')
            ->assertJsonPath('items.0.id', $ids[20])
            ->assertJsonPath('items.0.started_on', $date)
            ->assertJsonPath('items.0.completed_on', $date)
            ->assertJsonPath('items.19.id', $ids[1]);

        $this->assertEqualsCanonicalizing([
            'id', 'type', 'status', 'recipient_user_id', 'recipient_name',
            'book_title', 'started_on', 'completed_on',
        ], array_keys($response->json('items.0')));

        $this->getJson($url.'?page=2')
            ->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.id', $ids[0])
            ->assertJsonPath('items.1.id', $older->id);

        foreach (['0', '1001', 'text'] as $page) {
            $this->getJson($url.'?page='.$page)
                ->assertUnprocessable()->assertJsonValidationErrors('page');
        }
    }

    public function test_client_cannot_override_ownership_status_or_previous_visibility(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $item = $this->createItem($owner);
        $foreignItem = $this->createItem($other);

        $id = $this->actingAs($owner)->postJson(
            "/api/library/{$item->id}/circulations",
            [
                'type' => 'loan',
                'recipient_type' => 'external',
                'recipient_name' => 'Persona externa',
                'started_on' => now()->toDateString(),
                'user_id' => $other->id,
                'library_item_id' => $foreignItem->id,
                'book_id' => $foreignItem->book_id,
                'book_title' => 'Forged title',
                'status' => 'delivered',
                'previous_availability' => 'available_for_gift',
                'completed_on' => now()->toDateString(),
            ]
        )->assertCreated()
            ->assertJsonPath('movement.user_id', $owner->id)
            ->assertJsonPath('movement.library_item_id', $item->id)
            ->assertJsonPath('movement.book_id', $item->book_id)
            ->assertJsonPath('movement.book_title', 'Libro de prueba')
            ->assertJsonPath('movement.status', 'loaned')
            ->assertJsonPath('movement.previous_availability', 'not_offered')
            ->assertJsonPath('movement.completed_on', null)
            ->json('movement.id');

        $this->patchJson("/api/circulations/{$id}/complete", [
            'completed_on' => now()->toDateString(),
            'status' => 'delivered',
            'previous_availability' => 'available_for_gift',
        ])->assertOk()->assertJsonPath('movement.status', 'returned');
        $this->assertSame('not_offered', $item->fresh()->availability_status);
        $this->assertSame('not_offered', $foreignItem->fresh()->availability_status);
    }

    public function test_recipient_deletion_preserves_the_history_and_allows_return(): void
    {
        $owner = User::factory()->create();
        $recipient = User::factory()->create(['name' => 'Nombre historico']);
        $item = $this->createItem($owner);
        Friendship::create([
            'user_low_id' => min($owner->id, $recipient->id),
            'user_high_id' => max($owner->id, $recipient->id),
            'requested_by_id' => $owner->id,
            'status' => 'accepted',
        ]);

        $id = $this->actingAs($owner)->postJson(
            "/api/library/{$item->id}/circulations",
            [
                'type' => 'loan',
                'recipient_type' => 'circle',
                'recipient_user_id' => $recipient->id,
                'started_on' => now()->toDateString(),
            ]
        )->assertCreated()->json('movement.id');

        $recipient->delete();
        $this->getJson("/api/library/{$item->id}/circulations")
            ->assertOk()
            ->assertJsonPath('items.0.recipient_user_id', null)
            ->assertJsonPath('items.0.recipient_name', 'Nombre historico');

        $this->patchJson("/api/circulations/{$id}/complete", [
            'completed_on' => now()->toDateString(),
        ])->assertOk()->assertJsonPath('movement.status', 'returned');
        $this->assertSame('not_offered', $item->fresh()->availability_status);
        $this->assertSame(2, $owner->activities()->count());
    }
}
