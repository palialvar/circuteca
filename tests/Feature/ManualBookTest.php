<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManualBookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function input(array $changes = []): array
    {
        return array_replace([
            'title' => 'Libro manual',
            'reading_status' => 'to_read',
        ], $changes);
    }

    public function test_guests_cannot_create_manual_books(): void
    {
        $this->postJson('/api/library/manual', $this->input())->assertUnauthorized();
        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('library_items', 0);
    }

    public function test_minimal_creation_is_private_and_does_not_call_google(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $response = $this->actingAs($owner)->postJson('/api/library/manual', $this->input([
            'user_id' => $other->id,
            'book_id' => 999,
            'availability_status' => 'available_for_gift',
            'google_volume_id' => 'inventado',
            'thumbnail' => 'https://example.com/image.jpg',
            'source_url' => 'https://example.com',
        ]))->assertCreated()
            ->assertJsonPath('user_id', $owner->id)
            ->assertJsonPath('reading_status', 'to_read')
            ->assertJsonPath('availability_status', 'not_offered')
            ->assertJsonPath('book.authors', [])
            ->assertJsonPath('book.genres', [])
            ->assertJsonPath('book.google_volume_id', null)
            ->assertJsonPath('book.thumbnail', null)
            ->assertJsonPath('book.source_url', null);

        $id = $response->json('id');
        $this->getJson('/api/library/'.$id)->assertOk();
        $this->actingAs($other)->getJson('/api/library/'.$id)->assertForbidden();
        $this->getJson('/api/public/gifts')->assertOk()->assertJsonCount(0, 'items');
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('library_items', 1);
        $this->assertDatabaseCount('wishlist_items', 0);
        $this->assertDatabaseHas('activities', ['user_id' => $owner->id, 'type' => 'library.book_added']);
        Http::assertNothingSent();
    }

    public function test_metadata_and_isbn_are_normalized(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/library/manual', $this->input([
                'title' => '  Un   libro  ',
                'authors' => ['  Ana   Perez ', 'ana perez', 'Luis'],
                'genres' => ['  Ciencia   ficcion ', 'ciencia ficcion', 'Aventura'],
                'isbn' => '0-306-40615-2',
                'publisher' => '  Una   editorial ',
                'published_date' => '  2024-02-29  ',
                'description' => ' <p>Una sinopsis.</p> ',
                'reading_status' => 'reading',
            ]))->assertCreated()
            ->assertJsonPath('book.title', 'Un libro')
            ->assertJsonPath('book.authors', ['Ana Perez', 'Luis'])
            ->assertJsonPath('book.genres', ['Ciencia ficcion', 'Aventura'])
            ->assertJsonPath('book.isbn', '9780306406157')
            ->assertJsonPath('book.publisher', 'Una editorial')
            ->assertJsonPath('book.published_date', '2024-02-29')
            ->assertJsonPath('book.description', 'Una sinopsis.');
        Http::assertNothingSent();
    }

    public function test_partial_dates_and_all_reading_states_are_supported(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['to_read' => '2024', 'reading' => '2024-02', 'read' => '2024-02-29'] as $status => $date) {
            $this->postJson('/api/library/manual', $this->input([
                'title' => 'Libro '.$status,
                'reading_status' => $status,
                'published_date' => $date,
                'isbn' => $status === 'read' ? '978-0-306-40615-7' : null,
            ]))->assertCreated()->assertJsonPath('reading_status', $status)
                ->assertJsonPath('book.published_date', $date);
        }
        $this->assertDatabaseCount('wishlist_items', 0);
    }

    public function test_invalid_input_never_creates_partial_records(): void
    {
        $this->actingAs(User::factory()->create());
        $cases = [
            ['title', '   '],
            ['reading_status', 'want_to_read'],
            ['reading_status', 'loaned'],
            ['isbn', '9780306406158'],
            ['isbn', '0306406153'],
            ['authors', 'Autora'],
            ['authors', ['named' => 'Autora']],
            ['authors.0', [123]],
            ['genres', 'Novela'],
            ['genres.0', [123]],
            ['published_date', '2023-02-29'],
            ['published_date', '2024-13'],
            ['published_date', '0000'],
            ['published_date', '2024-2-1'],
            ['confirm_duplicate', 'yes'],
        ];
        foreach ($cases as [$field, $value]) {
            $inputField = explode('.', $field)[0];
            $this->postJson('/api/library/manual', $this->input([$inputField => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('books', 0);
        $this->assertDatabaseCount('library_items', 0);
        $this->assertDatabaseCount('activities', 0);
        Http::assertNothingSent();
    }

    public function test_duplicates_require_confirmation_and_create_distinct_copy_ids(): void
    {
        $this->actingAs(User::factory()->create());
        $input = $this->input(['authors' => ['Ana', 'Luis']]);
        $first = $this->postJson('/api/library/manual', $input)->assertCreated();
        $duplicate = $this->input(['title' => ' LIBRO   MANUAL ', 'authors' => ['luis', 'ANA']]);
        $this->postJson('/api/library/manual', $duplicate)->assertConflict()
            ->assertJsonValidationErrors('confirm_duplicate');
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('library_items', 1);
        $this->assertDatabaseCount('activities', 1);

        $second = $this->postJson('/api/library/manual', $duplicate + ['confirm_duplicate' => true])
            ->assertCreated();
        $this->assertNotSame($first->json('id'), $second->json('id'));
        $this->assertSame($first->json('book_id'), $second->json('book_id'));
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('library_items', 2);
        $this->assertDatabaseCount('activities', 2);
    }

    public function test_isbn_duplicate_detection_includes_google_books_but_excludes_other_libraries(): void
    {
        config(['services.google_books.key' => 'test-key']);
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response([
            'id' => 'volume-isbn',
            'volumeInfo' => [
                'title' => 'Titulo de Google',
                'industryIdentifiers' => [['type' => 'ISBN_13', 'identifier' => '9780306406157']],
            ],
        ])]);
        $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'volume_id' => 'volume-isbn', 'reading_status' => 'read',
        ])->assertCreated();
        $input = $this->input(['isbn' => '0306406152']);
        $this->postJson('/api/library/manual', $input)->assertConflict();
        $this->actingAs(User::factory()->create())->postJson('/api/library/manual', $input)
            ->assertCreated();
        $this->assertSame(1, Book::count());
    }
}
