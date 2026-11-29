<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CircleWishlistTest extends TestCase
{
    use RefreshDatabase;

    private function connect(User $viewer, User $member): void
    {
        Friendship::create([
            'user_low_id' => min($viewer->id, $member->id),
            'user_high_id' => max($viewer->id, $member->id),
            'requested_by_id' => $viewer->id,
            'status' => 'accepted',
        ]);
    }

    private function createBook(): Book
    {
        $identifier = (string) Str::uuid();

        return Book::create([
            'identity_key' => 'test:'.$identifier,
            'google_volume_id' => $identifier,
            'title' => 'Libro de prueba',
            'authors' => [],
            'thumbnail' => null,
            'description' => 'Metadata not included in the wishlist response.',
            'source_url' => 'https://example.com/libro',
        ]);
    }

    private function addWanted(User $owner): WishlistItem
    {
        return WishlistItem::create([
            'user_id' => $owner->id,
            'book_id' => $this->createBook()->id,
        ]);
    }

    public function test_only_the_selected_members_wishlist_is_exposed_and_cannot_be_edited(): void
    {
        $viewer = User::factory()->create();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $this->connect($viewer, $member);
        $wanted = $this->addWanted($member);
        $this->addWanted($viewer);
        $this->addWanted($other);
        LibraryItem::create([
            'user_id' => $member->id,
            'book_id' => $this->createBook()->id,
            'reading_status' => 'reading',
            'availability_status' => 'not_offered',
        ]);

        $url = "/api/circle/{$member->id}/wishlist";
        $this->actingAs($viewer)->getJson($url)
            ->assertOk()->assertExactJson([
                'person' => ['id' => $member->id, 'name' => $member->name],
                'items' => [[
                    'id' => $wanted->id,
                    'book' => $wanted->book->only(
                        'id', 'title', 'authors', 'thumbnail', 'source_url'
                    ),
                ]],
                'page' => 1,
                'last_page' => 1,
                'total' => 1,
            ]);

        $before = $wanted->fresh()->getAttributes();
        $this->deleteJson("/api/wishlist/{$wanted->id}")->assertForbidden();
        $this->postJson($url, ['book_id' => $wanted->book_id])->assertStatus(405);
        $this->assertSame($before, $wanted->fresh()->getAttributes());
        $this->assertDatabaseCount('wishlist_items', 3);
    }

    public function test_wishlist_is_paginated_newest_first(): void
    {
        $viewer = User::factory()->create();
        $member = User::factory()->create();
        $this->connect($viewer, $member);
        $ids = [];
        for ($number = 0; $number < 21; $number++) {
            $ids[] = $this->addWanted($member)->id;
        }
        $this->addWanted($viewer);

        $url = "/api/circle/{$member->id}/wishlist";
        $this->actingAs($viewer)->getJson($url)
            ->assertOk()
            ->assertJsonPath('total', 21)
            ->assertJsonPath('page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(20, 'items')
            ->assertJsonPath('items.0.id', $ids[20])
            ->assertJsonPath('items.19.id', $ids[1]);

        $this->getJson($url.'?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $ids[0]);
    }

    public function test_empty_wishlist_and_invalid_pages_are_handled(): void
    {
        $viewer = User::factory()->create();
        $member = User::factory()->create();
        $this->connect($viewer, $member);
        $url = "/api/circle/{$member->id}/wishlist";

        $this->actingAs($viewer)->getJson($url)
            ->assertOk()
            ->assertJsonCount(0, 'items')
            ->assertJsonPath('total', 0)
            ->assertJsonPath('last_page', 1);

        foreach (['0', '1001', 'text', '1.5'] as $page) {
            $this->getJson($url.'?page='.$page)
                ->assertUnprocessable()->assertJsonValidationErrors('page');
        }
    }
}
