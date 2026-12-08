<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicGiftTest extends TestCase
{
    use RefreshDatabase;

    private function createBook(array $attributes = []): Book
    {
        $identifier = (string) Str::uuid();

        return Book::create([
            'identity_key' => 'test:'.$identifier,
            'google_volume_id' => $identifier,
            'title' => 'Libro de prueba',
            'authors' => ['Autora de prueba'],
            'isbn' => '9780306406157',
            'publisher' => 'Editorial de prueba',
            'published_date' => '2020',
            'description' => 'Sinopsis de prueba.',
            'thumbnail' => null,
            'source_url' => 'https://books.google.com/',
            ...$attributes,
        ]);
    }

    private function addBook(
        User $owner,
        string $availability = 'available_for_gift',
        array $attributes = []
    ): LibraryItem {
        return LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $this->createBook($attributes)->id,
            'reading_status' => 'read',
            'availability_status' => $availability,
        ]);
    }

    public function test_guests_can_read_public_books_without_private_information(): void
    {
        $owner = User::factory()->create([
            'name' => 'Paloma',
            'location' => 'CABA',
        ]);
        $item = $this->addBook($owner);

        $response = $this->getJson('/api/public/gifts')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $item->id)
            ->assertJsonPath('items.0.owner.name', 'Paloma')
            ->assertJsonPath('items.0.owner.city', 'CABA');

        $this->assertEqualsCanonicalizing(
            ['id', 'book', 'owner', 'is_reserved'],
            array_keys($response->json('items.0'))
        );
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'city'],
            array_keys($response->json('items.0.owner'))
        );
        $this->assertEqualsCanonicalizing(
            ['id', 'title', 'authors', 'thumbnail'],
            array_keys($response->json('items.0.book'))
        );

        $detail = $this->getJson('/api/public/gifts/'.$item->id)
            ->assertOk()
            ->assertJsonPath('item.book.description', 'Sinopsis de prueba.')
            ->assertJsonPath('item.book.isbn', '9780306406157')
            ->assertJsonPath('item.owner.city', 'CABA');

        $this->assertEqualsCanonicalizing(
            ['id', 'book', 'owner', 'is_reserved'],
            array_keys($detail->json('item'))
        );
        $this->assertEqualsCanonicalizing(
            ['id', 'title', 'authors', 'thumbnail', 'isbn', 'publisher', 'published_date', 'description', 'language'],
            array_keys($detail->json('item.book'))
        );
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'city'],
            array_keys($detail->json('item.owner'))
        );

        foreach ([$response, $detail] as $result) {
            $this->assertStringNotContainsString($owner->email, $result->getContent());
            $this->assertStringNotContainsString($owner->password, $result->getContent());
        }

        // Una sesion iniciada tampoco amplía los datos del endpoint público.
        $this->actingAs($owner)->getJson('/api/public/gifts/'.$item->id)
            ->assertOk()->assertExactJson([
                'item' => [...$detail->json('item'), 'requested_by_viewer' => false],
            ]);
    }

    public function test_only_available_gifts_are_public_and_wishlist_is_excluded(): void
    {
        $owner = User::factory()->create();
        $available = $this->addBook($owner);

        foreach (['not_offered', 'available_for_loan', 'loaned', 'gift_pending', 'gifted', 'reserved'] as $status) {
            $hidden = $this->addBook($owner, $status);
            $this->getJson('/api/public/gifts/'.$hidden->id)->assertNotFound();
        }

        WishlistItem::create([
            'user_id' => $owner->id,
            'book_id' => $this->createBook()->id,
        ]);

        $this->getJson('/api/public/gifts')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $available->id)
            ->assertJsonPath('total', 1);
        $this->getJson('/api/public/gifts/999999')->assertNotFound();
    }

    public function test_active_movements_and_reservations_prevent_publication(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $withMovement = $this->addBook($owner);

        Circulation::create([
            'user_id' => $owner->id,
            'library_item_id' => $withMovement->id,
            'book_id' => $withMovement->book_id,
            'recipient_user_id' => $reader->id,
            'recipient_name' => $reader->name,
            'book_title' => $withMovement->book->title,
            'type' => 'gift',
            'status' => 'pending_delivery',
            'previous_availability' => 'available_for_gift',
            'started_on' => now()->toDateString(),
        ]);

        $withReservation = $this->addBook($owner);
        BookRequest::create([
            'library_item_id' => $withReservation->id,
            'requester_id' => $reader->id,
            'owner_id' => $owner->id,
            'type' => 'gift',
            'status' => 'reserved',
            'previous_availability' => 'available_for_gift',
            'reserved_at' => now(),
        ]);

        $this->getJson('/api/public/gifts')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.is_reserved', true);
        $this->getJson('/api/public/gifts/'.$withMovement->id)->assertNotFound();
        $this->getJson('/api/public/gifts/'.$withReservation->id)->assertOk()
            ->assertJsonPath('item.is_reserved', true);
    }

    public function test_pending_requests_do_not_hide_the_book_before_acceptance(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->addBook($owner);

        BookRequest::create([
            'library_item_id' => $item->id,
            'requester_id' => $reader->id,
            'owner_id' => $owner->id,
            'type' => 'gift',
            'status' => 'pending',
        ]);

        $this->getJson('/api/public/gifts')->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $item->id);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk();
    }

    public function test_guests_can_search_by_title_author_and_isbn(): void
    {
        $owner = User::factory()->create();
        $target = $this->addBook($owner, attributes: [
            'title' => 'El Principito',
            'authors' => ['Antoine de Saint-Exupéry'],
            'isbn' => '9780156012195',
        ]);
        $this->addBook($owner, attributes: [
            'title' => 'Otro libro',
            'authors' => ['Otra autora'],
            'isbn' => '9780306406157',
        ]);
        $this->addBook($owner, 'not_offered', [
            'title' => 'El Principito',
            'authors' => ['Antoine de Saint-Exupéry'],
            'isbn' => '9780156012195',
        ]);

        foreach (['principito', 'ANTOINE', '9780156012195', '  Principito  '] as $term) {
            $query = http_build_query(['q' => $term]);
            $this->getJson('/api/public/gifts?'.$query)
                ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $target->id);
        }

        $this->getJson('/api/public/gifts?q=inexistente')
            ->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('total', 0);
    }

    public function test_search_treats_special_characters_as_literal_text(): void
    {
        $owner = User::factory()->create();
        $target = $this->addBook($owner, attributes: ['title' => '100% lectura_!']);
        $this->addBook($owner, attributes: ['title' => 'Otro libro']);

        foreach (['%', '_', '!'] as $term) {
            $query = http_build_query(['q' => $term]);
            $this->getJson('/api/public/gifts?'.$query)
                ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $target->id);
        }

        $query = http_build_query(['q' => "' OR 1=1 --"]);
        $this->getJson('/api/public/gifts?'.$query)->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_results_are_paginated_and_missing_metadata_is_allowed(): void
    {
        $owner = User::factory()->create(['location' => null]);
        $ids = [];

        for ($index = 0; $index < 21; $index++) {
            $ids[] = $this->addBook($owner, attributes: ['authors' => [], 'thumbnail' => null])->id;
        }

        $firstPage = $this->getJson('/api/public/gifts')
            ->assertOk()->assertJsonCount(20, 'items')
            ->assertJsonPath('page', 1)->assertJsonPath('last_page', 2)->assertJsonPath('total', 21)
            ->assertJsonPath('items.0.id', $ids[20])
            ->assertJsonPath('items.0.book.authors', [])
            ->assertJsonPath('items.0.book.thumbnail', null)
            ->assertJsonPath('items.0.owner.city', null);

        $secondPage = $this->getJson('/api/public/gifts?page=2')
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $ids[0]);

        $this->assertSame([], array_intersect(
            array_column($firstPage->json('items'), 'id'),
            array_column($secondPage->json('items'), 'id')
        ));
    }

    public function test_invalid_search_and_page_parameters_are_rejected(): void
    {
        $this->getJson('/api/public/gifts?q[]=invalid')
            ->assertUnprocessable()->assertJsonValidationErrors('q');
        $query = http_build_query(['q' => str_repeat('a', 121)]);
        $this->getJson('/api/public/gifts?'.$query)
            ->assertUnprocessable()->assertJsonValidationErrors('q');

        foreach (['0', '-1', '1001', 'invalid'] as $page) {
            $this->getJson('/api/public/gifts?page='.$page)
                ->assertUnprocessable()->assertJsonValidationErrors('page');
        }
    }

    public function test_public_routes_are_read_only_and_withdrawn_books_disappear(): void
    {
        $owner = User::factory()->create();
        $item = $this->addBook($owner);
        $url = '/api/public/gifts/'.$item->id;
        $before = $item->fresh()->getAttributes();

        $this->postJson('/api/public/gifts', [])->assertStatus(405);
        $this->patchJson($url, ['availability_status' => 'not_offered'])->assertStatus(405);
        $this->deleteJson($url)->assertStatus(405);
        $this->assertSame($before, $item->fresh()->getAttributes());

        $this->postJson('/api/library/'.$item->id.'/requests', ['type' => 'gift'])->assertUnauthorized();
        $item->update(['availability_status' => 'not_offered']);
        $this->getJson($url)->assertNotFound();
        $this->getJson('/api/public/gifts')->assertOk()->assertJsonCount(0, 'items');
    }
}
