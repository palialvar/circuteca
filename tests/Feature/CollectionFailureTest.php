<?php

namespace Tests\Feature;

use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CollectionFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_books.key' => 'test-key']);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
    }

    public function test_google_failure_preserves_existing_wishlist(): void
    {
        Http::fake(['www.googleapis.com/books/v1/*' => Http::sequence()
            ->push(['id' => 'volume-1', 'volumeInfo' => ['title' => 'Libro uno']])
            ->push([], 503)
            ->push([], 503)
            ->push([], 503)]);

        $this->postJson('/api/wishlist', ['volume_id' => 'volume-1'])
            ->assertCreated();
        $this->postJson('/api/wishlist', ['volume_id' => 'volume-2'])
            ->assertStatus(503);
        Http::assertSentCount(4);
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('wishlist_items', 1);
        $this->getJson('/api/wishlist')
            ->assertOk()->assertJsonPath('0.book.title', 'Libro uno');
    }

    public function test_storage_failure_rolls_back_book_import(): void
    {
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response([
            'id' => 'volume-1',
            'volumeInfo' => ['title' => 'Libro de prueba'],
        ])]);
        LibraryItem::creating(function () {
            throw new \RuntimeException('Simulated storage failure');
        });

        try {
            $this->postJson('/api/library', [
                'volume_id' => 'volume-1', 'reading_status' => 'read',
            ])->assertStatus(500);
            $this->assertDatabaseCount('books', 0);
            $this->assertDatabaseCount('library_items', 0);
        } finally {
            LibraryItem::flushEventListeners();
        }
    }
}