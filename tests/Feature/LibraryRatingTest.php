<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class LibraryRatingTest extends TestCase
{
    use RefreshDatabase;

    private function item(User $user, string $availability = 'not_offered'): LibraryItem
    {
        $book = Book::create([
            'identity_key' => 'manual:rating-test',
            'title' => 'Libro de prueba',
            'authors' => ['Autora'],
        ]);

        return LibraryItem::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'reading_status' => 'reading',
            'availability_status' => $availability,
        ]);
    }

    public function test_owner_can_save_every_half_point_and_read_it_back(): void
    {
        $user = User::factory()->create();
        $item = $this->item($user);
        $this->actingAs($user);

        for ($halfPoints = 0; $halfPoints <= 10; $halfPoints++) {
            $rating = (float) ($halfPoints / 2);

            $this->patchJson('/api/library/'.$item->id, ['rating' => $rating])
                ->assertOk()
                ->assertJsonPath('rating', fn ($value) => (float) $value === $rating);

            $this->assertSame($rating, $item->fresh()->rating);
            $this->getJson('/api/library/'.$item->id)->assertOk()
                ->assertJsonPath('rating', fn ($value) => (float) $value === $rating);
            $this->getJson('/api/library')->assertOk()
                ->assertJsonPath('items.0.rating', fn ($value) => (float) $value === $rating);
        }

        $this->assertDatabaseCount('activities', 11);
    }

    public function test_unrated_zero_and_cleared_ratings_are_distinct(): void
    {
        $user = User::factory()->create();
        $item = $this->item($user);
        $this->actingAs($user)->getJson('/api/library/'.$item->id)
            ->assertOk()->assertJsonPath('rating', null);

        $this->patchJson('/api/library/'.$item->id, ['rating' => 0])->assertOk();
        $this->assertSame(0.0, $item->fresh()->rating);

        $this->patchJson('/api/library/'.$item->id, ['rating' => null])
            ->assertOk()->assertJsonPath('rating', null);
        $this->assertNull($item->fresh()->rating);
    }

    public function test_invalid_ratings_preserve_all_fields_and_do_not_record_activity(): void
    {
        $user = User::factory()->create();
        $item = $this->item($user);
        $item->update(['rating' => 3.5]);
        $before = $item->fresh()->getAttributes();
        $this->actingAs($user);

        foreach ([-0.5, 5.5, 1.25, 0.1, 'abc', '3,5', [], true] as $rating) {
            $this->patchJson('/api/library/'.$item->id, [
                'rating' => $rating,
                'reading_status' => 'read',
            ])->assertUnprocessable()->assertJsonValidationErrors('rating');

            $this->assertSame($before, $item->fresh()->getAttributes());
        }

        $this->assertDatabaseCount('activities', 0);
    }

    public function test_rating_and_status_updates_preserve_each_other(): void
    {
        $user = User::factory()->create();
        $item = $this->item($user, 'available_for_loan_and_gift');
        $this->actingAs($user)->patchJson('/api/library/'.$item->id, [
            'rating' => '4.5', 'user_id' => 999, 'book_id' => 999,
        ])->assertOk()->assertJsonPath('reading_status', 'reading')
            ->assertJsonPath('availability_status', 'available_for_loan_and_gift');

        $this->patchJson('/api/library/'.$item->id, ['reading_status' => 'read'])
            ->assertOk()->assertJsonPath('rating', 4.5);
        $this->patchJson('/api/library/'.$item->id, ['availability_status' => 'not_offered'])
            ->assertOk()->assertJsonPath('rating', 4.5);

        $this->assertDatabaseHas('library_items', [
            'id' => $item->id, 'user_id' => $user->id, 'book_id' => $item->book_id,
            'reading_status' => 'read', 'availability_status' => 'not_offered', 'rating' => 4.5,
        ]);
    }

    public function test_guests_and_other_users_cannot_rate_a_copy(): void
    {
        $item = $this->item(User::factory()->create());
        $this->patchJson('/api/library/'.$item->id, ['rating' => 5])->assertUnauthorized();
        $this->actingAs(User::factory()->create())
            ->patchJson('/api/library/'.$item->id, ['rating' => 5])->assertForbidden();

        $this->assertNull($item->fresh()->rating);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_ratings_are_independent_for_repeated_copies_and_other_owners(): void
    {
        $user = User::factory()->create();
        $first = $this->item($user);
        $second = LibraryItem::create([
            'user_id' => $user->id,
            'book_id' => $first->book_id,
            'reading_status' => 'reading',
        ]);
        $other = LibraryItem::create([
            'user_id' => User::factory()->create()->id,
            'book_id' => $first->book_id,
            'reading_status' => 'read',
        ]);

        $this->actingAs($user)->patchJson('/api/library/'.$first->id, ['rating' => 2.5])->assertOk();
        $this->patchJson('/api/library/'.$second->id, ['rating' => 4])->assertOk();
        $this->assertSame(2.5, $first->fresh()->rating);
        $this->assertSame(4.0, $second->fresh()->rating);
        $this->assertNull($other->fresh()->rating);
    }

    public function test_managed_availability_does_not_prevent_rating_a_copy(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (['loaned', 'reserved', 'gift_pending', 'gifted'] as $status) {
            $item = $this->item($user, $status);
            $this->patchJson('/api/library/'.$item->id, ['rating' => 3.5])
                ->assertOk()->assertJsonPath('rating', 3.5)
                ->assertJsonPath('availability_status', $status);
        }
    }

    public function test_invalid_or_conflicting_combined_updates_do_not_save_rating(): void
    {
        $user = User::factory()->create();
        $item = $this->item($user, 'loaned');
        $this->actingAs($user)->patchJson('/api/library/'.$item->id, [
            'rating' => 4.5, 'reading_status' => 'invalid',
        ])->assertUnprocessable();
        $this->patchJson('/api/library/'.$item->id, [
            'rating' => 4.5, 'availability_status' => 'not_offered',
        ])->assertConflict();
        $this->assertNull($item->fresh()->rating);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_activity_contains_rating_changes_and_repeated_values_do_not_duplicate_it(): void
    {
        $user = User::factory()->create();
        $item = $this->item($user);
        $this->actingAs($user)->patchJson('/api/library/'.$item->id, ['rating' => 3.5])->assertOk();
        $this->patchJson('/api/library/'.$item->id, ['rating' => 3.5])->assertOk();
        $this->assertDatabaseCount('activities', 1);
        $activity = $user->activities()->firstOrFail();
        $this->assertNull($activity->metadata['before']['rating']);
        $this->assertSame(3.5, $activity->metadata['after']['rating']);
    }

    public function test_activity_failure_rolls_back_the_rating(): void
    {
        $user = User::factory()->create();
        $item = $this->item($user);
        $item->update(['rating' => 2.5]);
        $this->mock(ActivityRecorder::class, function ($mock) {
            $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('Fallo simulado.'));
        });

        $this->actingAs($user)->patchJson('/api/library/'.$item->id, ['rating' => 4.5])
            ->assertStatus(500);
        $this->assertSame(2.5, $item->fresh()->rating);
        $this->assertDatabaseCount('activities', 0);
    }
}
