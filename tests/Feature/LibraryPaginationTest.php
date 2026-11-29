<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryPaginationTest extends TestCase
{
    use RefreshDatabase;

    private function item(User $user, array $authors = ['Autora'], ?array $genres = ['Novela'], string $title = 'Libro'): LibraryItem
    {
        $book = Book::create([
            'identity_key' => 'pagination:test', 'title' => $title, 'authors' => $authors, 'genres' => $genres,
        ]);

        return LibraryItem::create([
            'user_id' => $user->id, 'book_id' => $book->id, 'reading_status' => 'read',
            'availability_status' => 'not_offered',
        ]);
    }

    public function test_library_is_paginated_and_options_include_all_own_pages_only(): void
    {
        $owner = User::factory()->create();
        $oldest = $this->item($owner, ['Solo pagina dos'], ['Historia']);
        for ($index = 0; $index < 20; $index++) {
            $this->item($owner);
        }
        $this->item(User::factory()->create(), ['Persona ajena'], ['Genero ajeno']);
        $this->actingAs($owner)->getJson('/api/library')->assertOk()->assertJsonCount(20, 'items')
            ->assertJsonPath('total', 21)->assertJsonPath('last_page', 2)
            ->assertJsonPath('filter_options.authors', ['Autora', 'Solo pagina dos'])
            ->assertJsonPath('filter_options.genres', ['Historia', 'Novela']);
        $this->getJson('/api/library?page=2')->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $oldest->id);
        $this->getJson('/api/library?page=3')->assertJsonCount(0, 'items')->assertJsonPath('total', 21);
    }

    public function test_filters_combine_and_missing_genres_include_null_and_empty_arrays(): void
    {
        $owner = User::factory()->create();
        $both = $this->item($owner, ['Ana', 'Luis'], ['Novela', 'Historia']);
        $this->item($owner, ['Ana'], ['Poesia']);
        $this->item($owner, ['Luis'], []);
        $this->item($owner, ['Ana'], null);
        $this->actingAs($owner)->getJson('/api/library?author=Ana&genre=Historia')->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $both->id)
            ->assertJsonPath('filter_options.genres', ['Historia', 'Novela', 'Poesia']);
        $this->getJson('/api/library?without_genre=1')->assertJsonCount(2, 'items')
            ->assertJsonPath('filter_options.has_without_genre', true);
        $this->getJson('/api/library?author=Ana&without_genre=1')->assertJsonCount(1, 'items');
        $this->getJson('/api/library?genre=Inexistente')->assertJsonCount(0, 'items')->assertJsonPath('total', 0);
    }

    public function test_invalid_filters_and_guests_are_rejected(): void
    {
        $this->getJson('/api/library?page=1')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        foreach (['page=0', 'page=abc', 'author[]=Ana', 'genre[]=Novela', 'without_genre=bad', 'genre=Novela&without_genre=1'] as $parameters) {
            $this->getJson('/api/library?'.$parameters)->assertUnprocessable();
        }
        $this->getJson('/api/library')->assertOk()->assertJsonCount(0, 'items')
            ->assertJsonPath('filter_options.authors', [])->assertJsonPath('filter_options.genres', []);
    }

    public function test_titles_are_alphabetical_regardless_of_case_with_stable_copy_order(): void
    {
        $owner = User::factory()->create();
        $created = [];

        foreach (['zeta', 'beta', 'Alpha', 'alpha', 'Charlie'] as $title) {
            $created[] = $this->item($owner, title: $title);
        }

        $this->actingAs($owner)->getJson('/api/library')->assertOk()
            ->assertJsonPath('items.0.id', $created[3]->id)
            ->assertJsonPath('items.1.id', $created[2]->id)
            ->assertJsonPath('items.2.book.title', 'beta')
            ->assertJsonPath('items.3.book.title', 'Charlie')
            ->assertJsonPath('items.4.book.title', 'zeta');

        $this->patchJson('/api/library/'.$created[0]->id, ['rating' => 4.5])->assertOk();
        $this->getJson('/api/library')->assertOk()
            ->assertJsonPath('items.4.id', $created[0]->id);
    }

    public function test_alphabetical_order_is_applied_before_pagination_and_with_filters(): void
    {
        $owner = User::factory()->create();

        foreach (range(1, 25) as $number) {
            $this->item($owner, title: sprintf('Libro %02d', $number));
        }

        $this->actingAs($owner);

        foreach (['', '&author=Autora&genre=Novela'] as $filters) {
            $firstPage = $this->getJson('/api/library?page=1'.$filters)->assertOk()
                ->assertJsonCount(20, 'items')->assertJsonPath('total', 25);
            $lastPage = $this->getJson('/api/library?page=2'.$filters)->assertOk()
                ->assertJsonCount(5, 'items');

            $titles = array_merge(
                array_column(array_column($firstPage->json('items'), 'book'), 'title'),
                array_column(array_column($lastPage->json('items'), 'book'), 'title')
            );

            $this->assertSame(
                array_map(fn ($number) => sprintf('Libro %02d', $number), range(1, 25)),
                $titles
            );
        }
    }
}
