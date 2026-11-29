<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirculationLegacyLoanTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_loan_requires_explicit_previous_visibility(): void
    {
        $owner = User::factory()->create();

        $book = Book::create([
            'identity_key' => 'google:legacy-loan',
            'google_volume_id' => 'legacy-loan',
            'title' => 'Libro prestado anteriormente',
            'authors' => ['Autora'],
            'source_url' => 'https://example.com/libro',
        ]);

        $item = LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'read',
            'availability_status' => 'loaned',
        ]);

        $this->getJson("/api/library/{$item->id}")->assertUnauthorized();
        $this->getJson("/api/library/{$item->id}/circulations")
            ->assertUnauthorized();
        $this->postJson("/api/library/{$item->id}/circulations", [])
            ->assertUnauthorized();
        $this->patchJson('/api/circulations/999999/complete', [])
            ->assertUnauthorized();

        $this->actingAs($owner)->getJson("/api/library/{$item->id}")
            ->assertOk()
            ->assertJsonPath('active_circulation', null);

        $this->assertDatabaseCount('circulations', 0);

        $input = [
            'type' => 'loan',
            'recipient_type' => 'external',
            'recipient_name' => 'Persona externa',
            'started_on' => now()->subWeek()->toDateString(),
        ];

        $this->postJson("/api/library/{$item->id}/circulations", $input)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('previous_availability');

        $this->assertDatabaseCount('circulations', 0);
        $this->assertDatabaseCount('activities', 0);

        $id = $this->postJson("/api/library/{$item->id}/circulations", [
            ...$input,
            'previous_availability' => 'available_for_gift',
        ])->assertCreated()->json('movement.id');

        $this->patchJson("/api/circulations/{$id}/complete", [
            'completed_on' => now()->toDateString(),
        ])->assertOk()->assertJsonPath('movement.status', 'returned');

        $this->assertSame(
            'available_for_gift',
            $item->fresh()->availability_status
        );
        $this->assertSame(1, $item->circulations()->count());
        $this->assertSame(2, $owner->activities()->count());
    }
}