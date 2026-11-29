<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WishlistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_books.key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake(['www.googleapis.com/books/v1/*' => Http::response([
            'id' => 'volume-1',
            'volumeInfo' => ['title' => 'Libro de prueba'],
        ])]);
    }

    public function test_user_can_add_and_remove_without_duplicates(): void
    {
        $this->actingAs(User::factory()->create());
        $input = ['volume_id' => 'volume-1'];
        $id = $this->postJson('/api/wishlist', $input)
            ->assertCreated()->json('id');
        $this->postJson('/api/wishlist', $input)->assertConflict();
        $this->getJson('/api/wishlist')->assertOk()->assertJsonCount(1);
        $this->assertDatabaseCount('wishlist_items', 1);
        $this->deleteJson('/api/wishlist/'.$id)->assertNoContent();
        $this->getJson('/api/wishlist')->assertOk()->assertExactJson([]);
        $this->assertDatabaseCount('wishlist_items', 0);
        $this->assertDatabaseCount('books', 1);
    }

    public function test_users_cannot_access_other_users_collections(): void
    {
        $this->actingAs(User::factory()->create());
        $id = $this->postJson('/api/wishlist', ['volume_id' => 'volume-1'])
            ->assertCreated()->json('id');
        $this->postJson('/api/library', [
            'volume_id' => 'volume-1', 'reading_status' => 'read',
        ])->assertCreated();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/library')->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('total', 0);
        $this->getJson('/api/wishlist')->assertOk()->assertExactJson([]);
        $this->deleteJson('/api/wishlist/'.$id)->assertForbidden();
        $this->assertDatabaseCount('wishlist_items', 1);
        $this->assertDatabaseCount('library_items', 1);
    }
}
