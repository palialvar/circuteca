<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_books.key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response([
            'id' => 'volume-1',
            'volumeInfo' => [
                'title' => 'Libro de prueba',
                'authors' => ['Autora'],
                'industryIdentifiers' => [
                    ['type' => 'ISBN_13', 'identifier' => '9780306406157'],
                ],
            ],
        ])]);
    }

    public function test_user_can_add_book_without_duplicates(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $input = ['volume_id' => 'volume-1', 'reading_status' => 'reading'];

        $this->postJson('/api/library', $input)
            ->assertCreated()->assertJsonPath('reading_status', 'reading')
            ->assertJsonPath('book.title', 'Libro de prueba');
        $this->postJson('/api/library', $input)->assertConflict();
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('library_items', 1);
        $this->assertDatabaseHas('library_items', ['user_id' => $user->id]);
        $this->getJson('/api/library')->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_invalid_status_does_not_save_book(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['invalid', 'loaned', 'want_to_read'] as $status) {
            $this->postJson('/api/library', [
                'volume_id' => 'volume-1', 'reading_status' => $status,
            ])->assertUnprocessable()->assertJsonValidationErrors('reading_status');
        }
        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('library_items', 0);
        Http::assertNothingSent();
    }

    public function test_allowed_initial_statuses_do_not_create_wishlist_entries(): void
    {
        $bookIds = [];
        foreach (['to_read', 'reading', 'read'] as $status) {
            $user = User::factory()->create();
            $response = $this->actingAs($user)->postJson('/api/library', [
                'volume_id' => 'volume-1', 'reading_status' => $status,
            ])->assertCreated()->assertJsonPath('reading_status', $status);
            $bookIds[] = $response->json('book_id');
            $this->getJson('/api/library')->assertOk()->assertJsonCount(1, 'items')
                ->assertJsonPath('items.0.reading_status', $status);
        }
        $this->assertDatabaseCount('library_items', 3);
        $this->assertDatabaseCount('books', 1);
        $this->assertCount(1, array_unique($bookIds));
        $this->assertDatabaseCount('wishlist_items', 0);
    }
}
