<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CollectionActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_collection_activity_records_only_completed_changes(): void
    {
        config(['services.google_books.key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'www.googleapis.com/books/v1/*' => Http::response([
                'id' => 'volume-1',
                'volumeInfo' => ['title' => 'Libro de prueba'],
            ]),
        ]);

        $me = User::factory()->create();
        $this->actingAs($me);
        $input = ['volume_id' => 'volume-1', 'reading_status' => 'reading'];

        $id = $this->postJson('/api/library', $input)
            ->assertCreated()->json('id');

        $this->postJson('/api/library', $input)->assertConflict();
        $this->assertSame(1, $me->activities()->count());

        $this->postJson('/api/library', [
            ...$input,
            'confirm_duplicate' => true,
        ])->assertCreated();

        $this->patchJson("/api/library/{$id}", [
            'reading_status' => 'reading',
        ])->assertOk();
        $this->assertSame(2, $me->activities()->count());

        $this->patchJson("/api/library/{$id}", [
            'reading_status' => 'read',
            'availability_status' => 'available_for_gift',
        ])->assertOk();

        $wishlistId = $this->postJson('/api/wishlist', [
            'volume_id' => 'volume-1',
        ])->assertCreated()->json('id');

        $this->postJson('/api/wishlist', [
            'volume_id' => 'volume-1',
        ])->assertConflict();
        $this->assertSame(4, $me->activities()->count());

        $this->deleteJson("/api/wishlist/{$wishlistId}")->assertNoContent();
        $this->deleteJson("/api/library/{$id}")->assertNoContent();

        $this->assertSame([
            'library.book_added',
            'library.book_added',
            'library.book_updated',
            'wishlist.book_added',
            'wishlist.book_removed',
            'library.book_removed',
        ], $me->activities()->orderBy('id')->pluck('type')->all());

        $last = $me->activities()->orderByDesc('id')->firstOrFail();
        $this->assertSame('Libro de prueba', $last->metadata['title']);
        $this->assertDatabaseCount('library_items', 1);
        $this->assertDatabaseCount('wishlist_items', 0);
        $this->assertDatabaseCount('books', 1);
    }
}
