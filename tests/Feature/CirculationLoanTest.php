<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirculationLoanTest extends TestCase
{
    use RefreshDatabase;

    private function createItem(User $owner, string $availability): LibraryItem
    {
        $book = Book::create([
            'identity_key' => 'google:loan-test',
            'google_volume_id' => 'loan-test',
            'title' => 'Libro de prueba',
            'authors' => ['Autora'],
            'description' => 'Sinopsis de prueba',
            'source_url' => 'https://example.com/libro',
        ]);

        return LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'reading',
            'availability_status' => $availability,
        ]);
    }

    public function test_external_loan_and_return_restore_previous_visibility(): void
    {
        foreach (LibraryItem::MANUAL_AVAILABILITY_STATUSES as $availability) {
            $owner = User::factory()->create();
            $item = $this->createItem($owner, $availability);
            $this->actingAs($owner);

            $input = [
                'type' => 'loan',
                'recipient_type' => 'external',
                'recipient_name' => 'Lector externo',
                'started_on' => now()->subDay()->toDateString(),
            ];

            $id = $this->postJson(
                "/api/library/{$item->id}/circulations",
                $input
            )->assertCreated()
                ->assertJsonPath('movement.status', 'loaned')
                ->assertJsonPath('movement.recipient_name', 'Lector externo')
                ->assertJsonPath('movement.recipient_user_id', null)
                ->assertJsonPath('movement.previous_availability', $availability)
                ->json('movement.id');

            $this->getJson("/api/library/{$item->id}")
                ->assertOk()
                ->assertJsonPath('availability_status', 'loaned')
                ->assertJsonPath('book.description', 'Sinopsis de prueba')
                ->assertJsonPath('active_circulation.id', $id)
                ->assertJsonPath(
                    'active_circulation.recipient_name',
                    'Lector externo'
                );

            $this->postJson(
                "/api/library/{$item->id}/circulations",
                $input
            )->assertConflict();

            $this->patchJson("/api/library/{$item->id}", [
                'availability_status' => 'not_offered',
            ])->assertConflict();

            $this->deleteJson("/api/library/{$item->id}")
                ->assertConflict();

            $this->assertSame(1, $owner->activities()->count());

            $completion = ['completed_on' => now()->toDateString()];

            $this->patchJson(
                "/api/circulations/{$id}/complete",
                $completion
            )->assertOk()
                ->assertJsonPath('movement.status', 'returned')
                ->assertJsonPath(
                    'movement.completed_on',
                    $completion['completed_on']
                );

            $this->getJson("/api/library/{$item->id}")
                ->assertOk()
                ->assertJsonPath('availability_status', $availability)
                ->assertJsonPath('reading_status', 'reading')
                ->assertJsonPath('active_circulation', null);

            $this->patchJson(
                "/api/circulations/{$id}/complete",
                $completion
            )->assertConflict();

            $this->assertSame(2, $owner->activities()->count());
            $this->assertSame(1, $item->circulations()->count());
        }
    }
}