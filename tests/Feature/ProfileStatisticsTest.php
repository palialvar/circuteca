<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileStatisticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_statistics_count_only_the_users_current_items(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('statistics', [
                'library_total' => 0,
                'read_total' => 0,
                'wishlist_total' => 0,
                'loaned_total' => 0,
                'available_for_gift_total' => 0,
            ]);

        $copies = [
            [$me, 'read', 'not_offered'],
            [$me, 'reading', 'loaned'],
            [$me, 'to_read', 'available_for_gift'],
            [$me, 'read', 'available_for_gift'],
            [$other, 'read', 'available_for_gift'],
        ];

        foreach ($copies as [$owner, $reading, $availability]) {
            $book = Book::create([
                'identity_key' => 'google:misma-edicion',
                'google_volume_id' => 'misma-edicion',
                'title' => 'Libro de prueba',
                'authors' => ['Autor de prueba'],
                'source_url' => 'https://example.com/libro',
            ]);

            LibraryItem::create([
                'user_id' => $owner->id,
                'book_id' => $book->id,
                'reading_status' => $reading,
                'availability_status' => $availability,
            ]);
        }

        WishlistItem::create(['user_id' => $me->id, 'book_id' => $book->id]);

        $this->getJson('/api/profile')->assertOk()
            ->assertJsonPath('statistics.library_total', 4)
            ->assertJsonPath('statistics.read_total', 2)
            ->assertJsonPath('statistics.wishlist_total', 1)
            ->assertJsonPath('statistics.loaned_total', 1)
            ->assertJsonPath('statistics.available_for_gift_total', 2);
    }
}