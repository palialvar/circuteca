<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function createItem(
        User $user,
        string $availability = 'not_offered'
    ): LibraryItem {
        $book = Book::create([
            'identity_key' => 'google:availability-test',
            'google_volume_id' => 'availability-test',
            'title' => 'Libro de prueba',
            'authors' => ['Autora'],
            'source_url' => 'https://books.google.com/books?id=availability-test',
        ]);

        return LibraryItem::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'reading_status' => 'reading',
            'availability_status' => $availability,
        ]);
    }

    public function test_owner_can_change_manual_availability_without_changing_reading(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem($user);
        $this->actingAs($user);

        foreach (LibraryItem::MANUAL_AVAILABILITY_STATUSES as $status) {
            $expected = $status === 'available_for_gift' ? 'available_for_loan_and_gift' : $status;
            $this->patchJson('/api/library/'.$item->id, [
                'availability_status' => $status,
            ])->assertOk()
                ->assertJsonPath('availability_status', $expected)
                ->assertJsonPath('reading_status', 'reading');

            $this->assertDatabaseHas('library_items', [
                'id' => $item->id,
                'availability_status' => $expected,
                'reading_status' => 'reading',
            ]);

            $this->getJson('/api/library')
                ->assertOk()
                ->assertJsonPath('items.0.availability_status', $expected);
        }
    }

    public function test_circulation_states_cannot_be_assigned_directly(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem($user);
        $this->actingAs($user);

        foreach (['loaned', 'gift_pending', 'gifted'] as $status) {
            $this->patchJson('/api/library/'.$item->id, [
                'reading_status' => 'read',
                'availability_status' => $status,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('availability_status');
        }

        $this->assertDatabaseHas('library_items', [
            'id' => $item->id,
            'reading_status' => 'reading',
            'availability_status' => 'not_offered',
        ]);

        $this->assertDatabaseCount('activities', 0);
        $this->assertDatabaseCount('circulations', 0);
    }

    public function test_managed_availability_cannot_be_overwritten(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (['loaned', 'gift_pending', 'gifted'] as $status) {
            $item = $this->createItem($user, $status);

            $this->patchJson('/api/library/'.$item->id, [
                'reading_status' => 'read',
                'availability_status' => 'not_offered',
            ])->assertConflict();

            $this->assertDatabaseHas('library_items', [
                'id' => $item->id,
                'reading_status' => 'reading',
                'availability_status' => $status,
            ]);
        }

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_reading_changes_preserve_availability(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem($user, 'loaned');

        $this->actingAs($user)
            ->patchJson('/api/library/'.$item->id, [
                'reading_status' => 'read',
            ])->assertOk()
            ->assertJsonPath('reading_status', 'read')
            ->assertJsonPath('availability_status', 'loaned');

        $this->assertDatabaseHas('library_items', [
            'id' => $item->id,
            'reading_status' => 'read',
            'availability_status' => 'loaned',
        ]);
    }

    public function test_invalid_availability_preserves_both_states(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem($user);
        $this->actingAs($user);

        foreach (['invalid', '', null] as $status) {
            $this->patchJson('/api/library/'.$item->id, [
                'reading_status' => 'read',
                'availability_status' => $status,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('availability_status');
        }

        $this->assertDatabaseHas('library_items', [
            'id' => $item->id,
            'reading_status' => 'reading',
            'availability_status' => 'not_offered',
        ]);
    }

    public function test_other_users_cannot_change_availability(): void
    {
        $owner = User::factory()->create();
        $item = $this->createItem($owner);

        $this->actingAs(User::factory()->create())
            ->patchJson('/api/library/'.$item->id, [
                'availability_status' => 'available_for_gift',
            ])->assertForbidden();

        $this->assertDatabaseHas('library_items', [
            'id' => $item->id,
            'user_id' => $owner->id,
            'availability_status' => 'not_offered',
        ]);
    }

    public function test_guests_cannot_change_availability(): void
    {
        $item = $this->createItem(User::factory()->create());

        $this->patchJson('/api/library/'.$item->id, [
            'availability_status' => 'available_for_loan',
        ])->assertUnauthorized();

        $this->assertDatabaseHas('library_items', [
            'id' => $item->id,
            'availability_status' => 'not_offered',
        ]);
    }
}
