<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BookGenreImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_categories_are_saved_as_normalized_genres(): void
    {
        config(['services.google_books.key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response([
            'id' => 'genre-volume',
            'volumeInfo' => [
                'title' => 'Libro con categorias',
                'categories' => [' Fiction ', 'fiction', 'Science   Fiction', '', 42],
            ],
        ])]);
        $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'volume_id' => 'genre-volume', 'reading_status' => 'reading',
        ])->assertCreated()->assertJsonPath('book.genres', ['Fiction', 'Science Fiction']);
        $this->getJson('/api/library')->assertOk()
            ->assertJsonPath('items.0.book.genres', ['Fiction', 'Science Fiction']);
    }

    public function test_missing_google_categories_do_not_prevent_import(): void
    {
        config(['services.google_books.key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response([
            'id' => 'no-genres', 'volumeInfo' => ['title' => 'Sin categorias'],
        ])]);
        $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'volume_id' => 'no-genres', 'reading_status' => 'to_read',
        ])->assertCreated()->assertJsonPath('book.genres', []);
    }
}
