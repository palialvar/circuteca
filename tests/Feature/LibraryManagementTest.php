<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryManagementTest extends TestCase
{
    use RefreshDatabase;

    private function libraryItem(User $user): LibraryItem
    {
        $book = Book::create([
            'identity_key' => 'google:volume-1',
            'google_volume_id' => 'volume-1',
            'title' => 'Libro de prueba',
            'authors' => ['Autora'],
            'source_url' => 'https://books.google.com/books?id=volume-1',
        ]);

        return LibraryItem::create([
            'user_id' => $user->id, 'book_id' => $book->id, 'reading_status' => 'reading',
        ]);
    }

    public function test_owner_can_change_status_and_only_status_is_updated(): void
    {
        $user = User::factory()->create();
        $item = $this->libraryItem($user);
        $this->actingAs($user);

        $this->patchJson('/api/library/'.$item->id, [
            'reading_status' => 'read', 'user_id' => 999, 'book_id' => 999,
        ])->assertOk()->assertJsonPath('reading_status', 'read')
            ->assertJsonPath('book.title', 'Libro de prueba');
        $this->assertDatabaseHas('library_items', [
            'id' => $item->id, 'user_id' => $user->id,
            'book_id' => $item->book_id, 'reading_status' => 'read',
        ]);
        $this->getJson('/api/library')->assertOk()->assertJsonPath('items.0.reading_status', 'read');
        $this->patchJson('/api/library/'.$item->id, ['reading_status' => 'reading'])
            ->assertOk()->assertJsonPath('reading_status', 'reading');
    }

    public function test_invalid_and_missing_status_preserve_the_existing_item(): void
    {
        $user = User::factory()->create();
        $item = $this->libraryItem($user);
        $this->actingAs($user);

        foreach ([[], ['reading_status' => 'want_to_read'], ['reading_status' => 'loaned'], ['reading_status' => 'invalid']] as $input) {
            $this->patchJson('/api/library/'.$item->id, $input)
                ->assertUnprocessable()->assertJsonValidationErrors('reading_status');
        }
        $this->assertDatabaseHas('library_items', ['id' => $item->id, 'reading_status' => 'reading']);
    }

    public function test_allowed_statuses_remain_in_library(): void
    {
        $user = User::factory()->create();
        $item = $this->libraryItem($user);
        $this->actingAs($user);

        foreach (['to_read', 'reading', 'read'] as $status) {
            $this->patchJson('/api/library/'.$item->id, ['reading_status' => $status])
                ->assertOk()->assertJsonPath('reading_status', $status);
            $this->getJson('/api/library')->assertOk()->assertJsonCount(1, 'items')
                ->assertJsonPath('items.0.reading_status', $status);
            $this->assertDatabaseHas('library_items', ['id' => $item->id, 'reading_status' => $status]);
        }
        $this->assertDatabaseCount('wishlist_items', 0);
    }

    public function test_removal_preserves_shared_book_wishlist_and_other_library(): void
    {
        $user = User::factory()->create();
        $item = $this->libraryItem($user);
        $other = LibraryItem::create([
            'user_id' => User::factory()->create()->id,
            'book_id' => $item->book_id, 'reading_status' => 'read',
        ]);
        $wanted = WishlistItem::create(['user_id' => $user->id, 'book_id' => $item->book_id]);

        $this->actingAs($user)->deleteJson('/api/library/'.$item->id)->assertNoContent();
        $this->assertDatabaseMissing('library_items', ['id' => $item->id]);
        $this->assertDatabaseHas('library_items', ['id' => $other->id]);
        $this->assertDatabaseHas('books', ['id' => $item->book_id]);
        $this->assertDatabaseHas('wishlist_items', ['id' => $wanted->id]);
        $this->getJson('/api/library')->assertOk()->assertJsonCount(0, 'items');
        $this->deleteJson('/api/library/'.$item->id)->assertNotFound();
    }

    public function test_other_users_cannot_change_or_remove_the_item(): void
    {
        $item = $this->libraryItem(User::factory()->create());
        $this->actingAs(User::factory()->create());
        $this->patchJson('/api/library/'.$item->id, ['reading_status' => 'read'])->assertForbidden();
        $this->deleteJson('/api/library/'.$item->id)->assertForbidden();
        $this->assertDatabaseHas('library_items', ['id' => $item->id, 'reading_status' => 'reading']);
    }

    public function test_guests_cannot_change_or_remove_books(): void
    {
        $item = $this->libraryItem(User::factory()->create());
        $this->patchJson('/api/library/'.$item->id, ['reading_status' => 'read'])->assertUnauthorized();
        $this->deleteJson('/api/library/'.$item->id)->assertUnauthorized();
        $this->assertDatabaseHas('library_items', ['id' => $item->id, 'reading_status' => 'reading']);
    }
}
