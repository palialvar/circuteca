<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CircleBooksTest extends TestCase
{
    use RefreshDatabase;

    private function connect(
        User $first,
        User $second,
        string $status = 'accepted'
    ): void {
        Friendship::create([
            'user_low_id' => min($first->id, $second->id),
            'user_high_id' => max($first->id, $second->id),
            'requested_by_id' => $first->id,
            'status' => $status,
        ]);
    }

    private function createBook(array $attributes = []): Book
    {
        $identifier = (string) Str::uuid();

        return Book::create([
            'identity_key' => 'test:'.$identifier,
            'google_volume_id' => $identifier,
            'title' => 'Libro de prueba',
            'authors' => [],
            'source_url' => 'https://books.google.com/',
            ...$attributes,
        ]);
    }

    private function addBook(
        User $owner,
        string $availability,
        array $attributes = []
    ): LibraryItem {
        return LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $this->createBook($attributes)->id,
            'reading_status' => 'reading',
            'availability_status' => $availability,
        ]);
    }

    public function test_all_includes_non_private_books_of_the_selected_person(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->connect($viewer, $owner);

        $loan = $this->addBook($owner, 'available_for_loan');
        $gift = $this->addBook($owner, 'available_for_gift');

        $this->addBook($owner, 'not_offered');
        $loaned = $this->addBook($owner, 'loaned');
        $pending = $this->addBook($owner, 'gift_pending');
        $gifted = $this->addBook($owner, 'gifted');
        $reserved = $this->addBook($owner, 'reserved');
        $this->addBook($viewer, 'available_for_gift');
        $this->addBook($other, 'available_for_loan');

        WishlistItem::create([
            'user_id' => $owner->id,
            'book_id' => $this->createBook()->id,
        ]);

        $response = $this->actingAs($viewer)
            ->getJson('/api/circle/'.$owner->id.'/books')
            ->assertOk()
            ->assertJsonPath('person.id', $owner->id)
            ->assertJsonCount(6, 'items');

        $this->assertEqualsCanonicalizing(
            [$loan->id, $gift->id, $loaned->id, $pending->id, $reserved->id, $gifted->id],
            array_column($response->json('items'), 'id')
        );

        $this->assertSame(
            ['id', 'name'],
            array_keys($response->json('person'))
        );

        foreach ($response->json('items') as $item) {
            $this->assertSame(
                ['id', 'request_status', 'availability_status', 'book'],
                array_keys($item)
            );

            $this->assertSame(
                ['id', 'title', 'authors', 'thumbnail'],
                array_keys($item['book'])
            );
        }

        $this->assertStringNotContainsString(
            $owner->email,
            $response->getContent()
        );
    }

    public function test_filters_validation_and_empty_results(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();

        $this->connect($viewer, $owner);
        $this->actingAs($viewer);

        $url = '/api/circle/'.$owner->id.'/books';

        $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(0, 'items');

        $loan = $this->addBook($owner, 'available_for_loan');
        $gift = $this->addBook($owner, 'available_for_gift');
        $combined = $this->addBook($owner, 'available_for_loan_and_gift');

        $this->getJson($url.'?availability=available_for_loan')
            ->assertOk()
            ->assertJsonCount(2, 'items');

        $this->getJson($url.'?availability=available_for_gift')
            ->assertOk()
            ->assertJsonCount(2, 'items');

        $this->getJson($url.'?availability=available_for_loan_and_gift')
            ->assertOk()->assertJsonCount(2, 'items');

        $this->getJson($url.'?availability=all')
            ->assertOk()
            ->assertJsonCount(3, 'items');

        $this->getJson($url.'?availability=not_offered')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('availability');

        $this->getJson($url.'?page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');
    }

    public function test_active_reservations_and_loans_appear_only_in_all_without_exposing_private_data(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();
        $this->connect($viewer, $owner);
        $reserved = $this->addBook($owner, 'available_for_loan_and_gift');
        BookRequest::create(['library_item_id' => $reserved->id, 'owner_id' => $owner->id,
            'requester_id' => $viewer->id, 'type' => 'gift', 'status' => 'pending']);
        $loaned = $this->addBook($owner, 'loaned');
        $private = $this->addBook($owner, 'not_offered', ['title' => 'Título privado secreto']);
        foreach ([$loaned, $private] as $item) {
            Circulation::create(['user_id' => $owner->id, 'library_item_id' => $item->id,
                'book_id' => $item->book_id, 'book_title' => $item->book->title,
                'recipient_name' => 'Destinatario secreto', 'type' => 'loan', 'status' => 'loaned',
                'previous_availability' => 'available_for_loan', 'started_on' => '2026-12-08']);
        }
        $url = '/api/circle/'.$owner->id.'/books';
        $response = $this->actingAs($viewer)->getJson($url.'?availability=all')->assertOk()->assertJsonCount(2, 'items');
        $items = collect($response->json('items'))->keyBy('id');
        $this->assertSame('reserved', $items[$reserved->id]['availability_status']);
        $this->assertSame('pending', $items[$reserved->id]['request_status']);
        $this->assertSame('loaned', $items[$loaned->id]['availability_status']);
        $this->assertStringNotContainsString('Título privado secreto', $response->getContent());
        $this->assertStringNotContainsString('Destinatario secreto', $response->getContent());
        foreach (['available_for_loan', 'available_for_gift', 'available_for_loan_and_gift'] as $filter) {
            $this->getJson($url.'?availability='.$filter)->assertOk()->assertJsonCount(0, 'items');
        }
        $this->postJson('/api/library/'.$loaned->id.'/requests', ['type' => 'loan'])->assertStatus(409);
    }

    public function test_friend_can_read_copy_details_but_not_history_or_private_copies(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();
        $this->connect($viewer, $owner);
        $item = $this->addBook($owner, 'loaned', ['title' => 'Dracula', 'language' => 'en', 'description' => 'Sinopsis original']);
        $item->custom_title = 'Drácula';
        $item->custom_language = 'Español';
        $item->synopsis = 'Sinopsis de este ejemplar';
        $item->save();
        Circulation::create(['user_id' => $owner->id, 'library_item_id' => $item->id,
            'book_id' => $item->book_id, 'book_title' => 'Título histórico', 'recipient_name' => 'Destinatario secreto',
            'type' => 'loan', 'status' => 'loaned', 'previous_availability' => 'available_for_loan', 'started_on' => '2026-12-08']);
        $url = '/api/circle/'.$owner->id.'/books/'.$item->id;
        $this->getJson($url)->assertUnauthorized();
        $response = $this->actingAs($viewer)->getJson($url)->assertOk()
            ->assertJsonPath('person.name', $owner->name)
            ->assertJsonPath('item.book.title', 'Drácula')
            ->assertJsonPath('item.book.language', 'Español')
            ->assertJsonPath('item.book.description', 'Sinopsis de este ejemplar');
        $this->assertSame(['id', 'book'], array_keys($response->json('item')));
        foreach (['Destinatario secreto', 'Título histórico', $owner->email, 'active_circulation', 'rating', 'reading_status'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
        foreach (LibraryItem::CIRCLE_VISIBLE_STATUSES as $status) {
            $item->update(['availability_status' => $status]);
            $this->getJson($url)->assertOk();
        }
        $item->update(['availability_status' => 'not_offered']);
        $this->getJson($url)->assertNotFound()->assertDontSee('Sinopsis de este ejemplar');
    }

    public function test_detail_requires_active_friendship_and_matching_owner(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $item = $this->addBook($owner, 'available_for_loan');
        $url = '/api/circle/'.$owner->id.'/books/'.$item->id;
        $this->actingAs($viewer)->getJson($url)->assertForbidden();
        $this->connect($viewer, $owner);
        $this->connect($viewer, $other);
        $this->getJson('/api/circle/'.$other->id.'/books/'.$item->id)->assertNotFound();
        $owner->forceFill(['is_active' => false])->save();
        $this->getJson($url)->assertForbidden();
        $owner->forceFill(['is_active' => true])->save();
        Friendship::query()->update(['status' => 'rejected']);
        $this->getJson($url)->assertForbidden();
    }

    public function test_no_relationship_pending_and_rejected_cannot_access_books(): void
    {
        $viewer = User::factory()->create();
        $this->actingAs($viewer);

        foreach ([null, 'pending', 'rejected'] as $status) {
            $owner = User::factory()->create();

            if ($status !== null) {
                $this->connect($viewer, $owner, $status);
            }

            $this->addBook($owner, 'available_for_gift');

            $this->getJson('/api/circle/'.$owner->id.'/books')
                ->assertForbidden();
        }
    }

    public function test_circle_lists_only_accepted_people_without_emails(): void
    {
        $viewer = User::factory()->create();
        $this->actingAs($viewer);

        $this->getJson('/api/circle')
            ->assertOk()
            ->assertJsonCount(0, 'items');

        $accepted = User::factory()->create();
        $pending = User::factory()->create();
        $rejected = User::factory()->create();

        $this->connect($accepted, $viewer);
        $this->connect($viewer, $pending, 'pending');
        $this->connect($viewer, $rejected, 'rejected');

        $response = $this->getJson('/api/circle')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $accepted->id);

        $this->assertSame(
            ['id', 'name', 'photo_url'],
            array_keys($response->json('items.0'))
        );

        $this->assertStringNotContainsString(
            $accepted->email,
            $response->getContent()
        );
    }

    public function test_circle_members_cannot_modify_or_remove_others_books(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();

        $this->connect($viewer, $owner);
        $item = $this->addBook($owner, 'available_for_loan');

        $this->actingAs($viewer)
            ->patchJson('/api/library/'.$item->id, [
                'availability_status' => 'not_offered',
            ])->assertForbidden();

        $this->deleteJson('/api/library/'.$item->id)
            ->assertForbidden();

        $this->assertDatabaseHas('library_items', [
            'id' => $item->id,
            'user_id' => $owner->id,
            'availability_status' => 'available_for_loan',
        ]);
    }

    public function test_repeated_editions_remain_separate_and_missing_metadata_is_allowed(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();

        $this->connect($viewer, $owner);

        $edition = [
            'identity_key' => 'isbn:9780306406157',
            'google_volume_id' => 'same-edition',
            'isbn' => '9780306406157',
            'authors' => [],
            'thumbnail' => null,
        ];

        $first = $this->addBook(
            $owner,
            'available_for_loan',
            $edition
        );

        $second = LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $first->book_id,
            'reading_status' => 'reading',
            'availability_status' => 'available_for_gift',
        ]);

        $this->assertSame($first->book_id, $second->book_id);

        $response = $this->actingAs($viewer)
            ->getJson('/api/circle/'.$owner->id.'/books')
            ->assertOk()
            ->assertJsonCount(2, 'items');

        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            array_column($response->json('items'), 'id')
        );

        foreach ($response->json('items') as $item) {
            $this->assertSame([], $item['book']['authors']);
            $this->assertNull($item['book']['thumbnail']);
        }
    }
}
