<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SharedBookCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_books.key' => 'test-key']);
        Http::preventStrayRequests();
    }

    private function book(array $changes = []): Book
    {
        return Book::create(array_replace([
            'identity_key' => 'isbn:9780306406157',
            'google_volume_id' => 'known-volume',
            'title' => 'Libro conocido',
            'authors' => ['Autora'],
            'isbn' => '9780306406157',
            'description' => 'Sinopsis guardada',
        ], $changes));
    }

    private function volume(string $id, string $isbn = '9780306406157'): array
    {
        return ['id' => $id, 'volumeInfo' => [
            'title' => 'Libro conocido', 'authors' => ['Autora'],
            'industryIdentifiers' => [['type' => 'ISBN_13', 'identifier' => $isbn]],
        ]];
    }

    public function test_search_combines_local_and_google_without_duplicate_editions_or_private_fields(): void
    {
        $book = $this->book();
        Http::fake(['www.googleapis.com/books/v1/volumes*' => Http::response(['items' => [
            $this->volume('known-volume'), $this->volume('another-google-id'),
            $this->volume('new-volume', '9780140328721'), $this->volume('new-volume', '9780140328721'),
        ]])]);

        $response = $this->actingAs(User::factory()->create())
            ->getJson('/api/books/search?q=Libro')->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.book_id', $book->id)
            ->assertJsonPath('items.1.book_id', null)
            ->assertJsonPath('items.1.google_volume_id', 'new-volume');
        $this->assertSame([
            'book_id', 'google_volume_id', 'title', 'authors', 'isbn', 'publisher',
            'published_date', 'language', 'description', 'thumbnail', 'source_url',
        ], array_keys($response->json('items.0')));
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('library_items', 0);
    }

    public function test_local_results_and_selection_work_when_google_is_unavailable(): void
    {
        $book = $this->book();
        // La falta de configuración también permite usar el catálogo guardado.
        config(['services.google_books.key' => null]);
        $this->actingAs(User::factory()->create())->getJson('/api/books/search?q=Libro')
            ->assertOk()->assertJsonPath('items.0.book_id', $book->id)
            ->assertJsonPath('warning', 'Mostramos los libros guardados en Circuteca. No pudimos ampliar la búsqueda en Google Books.');
        $this->postJson('/api/library', ['book_id' => $book->id, 'reading_status' => 'reading'])
            ->assertCreated()->assertJsonPath('book_id', $book->id);
        $this->postJson('/api/wishlist', ['book_id' => $book->id])->assertCreated();
        $this->getJson('/api/books/search?q=Inexistente')->assertStatus(503);
        $this->assertDatabaseCount('books', 1);
        Http::assertNothingSent();
    }

    public function test_google_503_keeps_local_results_and_a_warning(): void
    {
        $book = $this->book();
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response([], 503)]);
        $this->actingAs(User::factory()->create())->getJson('/api/books/search?q=Libro')
            ->assertOk()->assertJsonPath('items.0.book_id', $book->id)
            ->assertJsonStructure(['warning']);
    }

    public function test_two_owners_share_a_book_and_a_known_volume_does_not_need_google_again(): void
    {
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response($this->volume('new-volume'))]);
        $first = $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'volume_id' => 'new-volume', 'reading_status' => 'reading',
        ])->assertCreated();
        Http::assertSentCount(1);
        $second = $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'volume_id' => 'new-volume', 'reading_status' => 'read',
        ])->assertCreated();
        Http::assertSentCount(1);
        $this->assertSame($first->json('book_id'), $second->json('book_id'));
        $this->assertNotSame($first->json('id'), $second->json('id'));
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('library_items', 2);
    }

    public function test_confirmed_copies_share_metadata_but_keep_independent_status_rating_and_removal(): void
    {
        $book = $this->book();
        $owner = User::factory()->create();
        $input = ['book_id' => $book->id, 'reading_status' => 'reading'];
        $first = $this->actingAs($owner)->postJson('/api/library', $input)->assertCreated()->json('id');
        $this->postJson('/api/library', $input)->assertConflict();
        $second = $this->postJson('/api/library', $input + ['confirm_duplicate' => true])
            ->assertCreated()->json('id');
        $this->patchJson('/api/library/'.$first, ['rating' => 4.5, 'reading_status' => 'read'])->assertOk();
        $this->assertSame('reading', LibraryItem::findOrFail($second)->reading_status);
        $this->assertNull(LibraryItem::findOrFail($second)->rating);
        WishlistItem::create(['user_id' => User::factory()->create()->id, 'book_id' => $book->id]);
        $this->deleteJson('/api/library/'.$first)->assertNoContent();
        $this->assertDatabaseHas('library_items', ['id' => $second, 'book_id' => $book->id]);
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('wishlist_items', 1);
        Http::assertNothingSent();
    }

    public function test_different_google_ids_with_same_isbn_reuse_the_existing_edition(): void
    {
        $known = $this->book();
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response($this->volume('new-google-id'))]);
        $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'volume_id' => 'new-google-id', 'reading_status' => 'to_read',
        ])->assertCreated()->assertJsonPath('book_id', $known->id);
        $this->assertDatabaseCount('books', 1);
        $this->assertSame('Sinopsis guardada', $known->fresh()->description);
    }

    public function test_same_title_with_different_isbn_stays_a_different_edition(): void
    {
        $known = $this->book();
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response($this->volume('different-edition', '9780140328721'))]);
        $response = $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'volume_id' => 'different-edition', 'reading_status' => 'to_read',
        ])->assertCreated();
        $this->assertNotSame($known->id, $response->json('book_id'));
        $this->assertDatabaseCount('books', 2);
    }

    public function test_legacy_duplicates_keep_references_and_future_additions_reuse_a_canonical_book(): void
    {
        $first = $this->book();
        $second = $this->book();
        $owner = User::factory()->create();
        $copy = LibraryItem::create(['user_id' => $owner->id, 'book_id' => $second->id, 'reading_status' => 'read']);
        $this->actingAs($owner)->postJson('/api/library', ['book_id' => $first->id, 'reading_status' => 'read'])
            ->assertConflict();
        $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'book_id' => $second->id, 'reading_status' => 'to_read',
        ])->assertCreated()->assertJsonPath('book_id', $first->id);
        $this->assertSame($second->id, $copy->fresh()->book_id);
        $this->assertDatabaseCount('books', 2);
        Http::assertNothingSent();
    }

    public function test_legacy_manual_book_without_isbn_can_be_selected_and_reused(): void
    {
        $book = $this->book(['identity_key' => 'manual:old-uuid', 'google_volume_id' => null, 'isbn' => null]);
        $owner = User::factory()->create();
        LibraryItem::create(['user_id' => $owner->id, 'book_id' => $book->id, 'reading_status' => 'read']);
        $this->actingAs($owner)->postJson('/api/library', ['book_id' => $book->id, 'reading_status' => 'read'])
            ->assertConflict();
        $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'book_id' => $book->id, 'reading_status' => 'to_read',
        ])->assertCreated()->assertJsonPath('book_id', $book->id);
        $this->assertDatabaseCount('books', 1);
        Http::assertNothingSent();
    }

    public function test_invalid_or_ambiguous_sources_are_rejected_and_guest_access_is_denied(): void
    {
        $book = $this->book();
        $this->postJson('/api/library', ['book_id' => $book->id])->assertUnauthorized();
        $this->getJson('/api/books/search?q=Libro')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        foreach (['/api/library', '/api/wishlist'] as $path) {
            $this->postJson($path, ['reading_status' => 'read'])->assertUnprocessable();
            $this->postJson($path, ['book_id' => 999999, 'reading_status' => 'read'])->assertUnprocessable();
            $this->postJson($path, ['book_id' => $book->id, 'volume_id' => 'known-volume', 'reading_status' => 'read'])
                ->assertUnprocessable();
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('library_items', 0);
    }

    public function test_local_search_is_paginated_handles_literal_patterns_and_matches_isbn_10(): void
    {
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response(['items' => []])]);
        $known = $this->book(['title' => '100% Libro']);
        for ($index = 0; $index < 24; $index++) {
            $this->book(['identity_key' => 'google:'.$index, 'google_volume_id' => 'vol-'.$index, 'isbn' => null]);
        }
        $this->actingAs(User::factory()->create())->getJson('/api/books/search?q=Libro&page=0')
            ->assertOk()->assertJsonCount(20, 'items')->assertJsonPath('has_more', true);
        $this->getJson('/api/books/search?q=Libro&page=1')->assertOk()
            ->assertJsonCount(5, 'items')->assertJsonPath('has_more', false);
        $this->getJson('/api/books/search?q=100%25')->assertOk()->assertJsonCount(1, 'items');
        $this->getJson('/api/books/search?q=0306406152')->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.book_id', $known->id);
    }

    public function test_catalog_key_has_a_database_unique_constraint(): void
    {
        $book = $this->book(['catalog_key' => 'isbn:9780306406157']);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->book(['catalog_key' => $book->catalog_key]);
    }
}
