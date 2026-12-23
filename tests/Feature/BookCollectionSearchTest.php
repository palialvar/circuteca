<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookCollectionSearchTest extends TestCase
{
    use RefreshDatabase;

    private function item(User $owner, string $title, array $authors = ['Autora'], string $status = 'available_for_loan'): LibraryItem
    {
        $book = Book::create([
            'identity_key' => 'search:'.uniqid(), 'title' => $title,
            'authors' => $authors, 'genres' => ['Novela'], 'isbn' => '9780306406157',
        ]);

        return LibraryItem::create([
            'user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'read', 'availability_status' => $status,
        ]);
    }

    private function connect(User $viewer, User $owner): void
    {
        Friendship::create([
            'user_low_id' => min($viewer->id, $owner->id),
            'user_high_id' => max($viewer->id, $owner->id),
            'requested_by_id' => $viewer->id, 'status' => 'accepted',
        ]);
    }

    public function test_own_search_matches_partial_titles_authors_and_custom_titles(): void
    {
        $owner = User::factory()->create();
        $book = $this->item($owner, 'Dracula', ['Bram Stoker'], 'not_offered');
        $book->forceFill(['custom_title' => 'Drácula, edición ilustrada'])->save();
        $this->item(User::factory()->create(), 'Drácula, edición ilustrada', ['Bram Stoker']);

        foreach (['Drácula', 'ilustrada', 'STOKER', '  Bram  '] as $term) {
            $this->actingAs($owner)->getJson('/api/library?'.http_build_query(['q' => $term]))
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $book->id);
        }
        $this->getJson('/api/library?q=Dracula')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_search_runs_before_pagination_and_combines_with_author_and_genre_filters(): void
    {
        $owner = User::factory()->create();
        for ($i = 0; $i < 22; $i++) $this->item($owner, 'Historia '.$i, ['Ana']);
        $this->item($owner, 'Historia de otro autor', ['Bruno']);
        $this->item($owner, 'Otro libro', ['Ana']);

        $url = '/api/library?'.http_build_query(['q' => 'historia', 'author' => 'Ana', 'genre' => 'Novela']);
        $this->actingAs($owner)->getJson($url)->assertOk()
            ->assertJsonPath('total', 22)->assertJsonPath('last_page', 2)->assertJsonCount(20, 'items');
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(2, 'items');
        $this->getJson('/api/library')->assertOk()->assertJsonPath('total', 24);
    }

    public function test_circle_search_keeps_private_books_and_other_owners_out(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();
        $this->connect($viewer, $owner);
        $visible = $this->item($owner, 'La isla', ['Ana']);
        $reserved = $this->item($owner, 'La isla reservada', ['Ana'], 'reserved');
        $this->item($owner, 'La isla privada', ['Ana'], 'not_offered');
        $this->item(User::factory()->create(), 'La isla', ['Ana']);
        $this->item($owner, 'Otro libro', ['Bruno']);

        $url = '/api/circle/'.$owner->id.'/books';
        $result = $this->actingAs($viewer)->getJson($url.'?q=isla')->assertOk()->assertJsonCount(2, 'items');
        $this->assertEqualsCanonicalizing([$visible->id, $reserved->id], array_column($result->json('items'), 'id'));
        $this->getJson($url.'?q=ana&availability=available_for_loan')->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $visible->id);
        $this->getJson($url.'?q=privada')->assertOk()->assertJsonCount(0, 'items');
        $this->actingAs(User::factory()->create())->getJson($url.'?q=isla')->assertForbidden();
    }

    public function test_public_catalog_search_uses_corrected_title_authors_and_isbn(): void
    {
        $owner = User::factory()->create();
        $gift = $this->item($owner, 'Original', ['Gabriel García Márquez'], 'available_for_loan_and_gift');
        $gift->forceFill(['custom_title' => 'Cien años de soledad'])->save();
        $this->item($owner, 'Cien años de soledad', ['Gabriel García Márquez'], 'not_offered');
        foreach (['Cien años', 'García', 'Márquez', '9780306406157'] as $term) {
            $this->getJson('/api/public/gifts?'.http_build_query(['q' => $term]))
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $gift->id);
        }
    }

    public function test_wildcards_are_literal_and_invalid_searches_are_rejected(): void
    {
        $owner = User::factory()->create();
        $literal = $this->item($owner, '100%_! real');
        $this->item($owner, '100 por ciento');
        $this->actingAs($owner)->getJson('/api/library?'.http_build_query(['q' => '%_!']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $literal->id);
        $this->getJson('/api/library?q[]=texto')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/api/library?'.http_build_query(['q' => str_repeat('a', 121)]))
            ->assertUnprocessable()->assertJsonValidationErrors('q');
    }
}
