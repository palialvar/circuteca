<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class LibraryCoverTest extends TestCase
{
    use RefreshDatabase;

    private function copy(User $owner, ?Book $book = null): LibraryItem
    {
        $book ??= Book::create([
            'identity_key' => 'google:test', 'google_volume_id' => 'test',
            'title' => 'Libro compartido', 'authors' => ['Autora'],
            'thumbnail' => 'https://example.com/original.jpg',
        ]);

        return LibraryItem::create([
            'user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'reading', 'availability_status' => 'available_for_gift',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.book_covers_disk' => 'public']);
        Storage::fake('public');
    }

    public function test_cover_is_personal_and_used_in_library_and_public_catalog(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $second = $this->copy($owner, $item->book);
        $other = $this->copy(User::factory()->create(), $item->book);

        $response = $this->actingAs($owner)->postJson('/api/library/'.$item->id.'/cover', [
            'cover' => UploadedFile::fake()->image('foto.jpg', 1000, 1500),
        ])->assertOk()->assertJsonMissingPath('cover_path');
        $path = $item->fresh()->cover_path;
        $url = url('/storage/'.$path);
        $response->assertJsonPath('cover_url', $url)
            ->assertJsonPath('book.thumbnail', 'https://example.com/original.jpg');
        $this->assertNull($second->fresh()->cover_path);
        $this->assertNull($other->fresh()->cover_path);
        $this->assertSame('https://example.com/original.jpg', $item->book->fresh()->thumbnail);
        $this->assertTrue(Storage::disk('public')->exists($path));
        $image = getimagesize(Storage::disk('public')->path($path));
        $this->assertLessThanOrEqual(800, $image[0]);
        $this->assertLessThanOrEqual(1200, $image[1]);
        $this->assertSame('image/webp', $image['mime']);
        $this->getJson('/api/library/'.$item->id)->assertJsonPath('cover_url', $url);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk()->assertJsonPath('item.book.thumbnail', $url);
        $public = $this->getJson('/api/public/gifts')->assertOk()->json('items');
        $this->assertSame($url, collect($public)->firstWhere('id', $item->id)['book']['thumbnail']);
        $this->assertDatabaseCount('activities', 1);

        $friend = User::factory()->create();
        Friendship::create([
            'user_low_id' => min($owner->id, $friend->id),
            'user_high_id' => max($owner->id, $friend->id),
            'requested_by_id' => $owner->id, 'status' => 'accepted',
        ]);
        $circle = $this->actingAs($friend)->getJson('/api/circle/'.$owner->id.'/books')
            ->assertOk()->json('items');
        $this->assertSame($url, collect($circle)->firstWhere('id', $item->id)['book']['thumbnail']);
        BookRequest::create([
            'library_item_id' => $item->id, 'requester_id' => $friend->id,
            'owner_id' => $owner->id, 'type' => 'gift', 'status' => 'pending',
        ]);
        $this->actingAs($owner)->getJson('/api/book-requests')->assertOk()->assertJsonPath('items.0.thumbnail', $url);
    }

    public function test_replacement_restore_and_removal_clean_up_only_copy_images(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $this->actingAs($owner);
        $endpoint = '/api/library/'.$item->id.'/cover';
        $this->postJson($endpoint, ['cover' => UploadedFile::fake()->image('a.png')])->assertOk();
        $first = $item->fresh()->cover_path;
        $this->postJson($endpoint, ['cover' => UploadedFile::fake()->image('b.png')])->assertOk();
        $second = $item->fresh()->cover_path;
        $this->assertNotSame($first, $second);
        $this->assertFalse(Storage::disk('public')->exists($first));
        $this->postJson($endpoint, ['remove_cover' => '1'])->assertOk()->assertJsonPath('cover_url', null);
        $this->assertFalse(Storage::disk('public')->exists($second));
        $this->assertSame('https://example.com/original.jpg', $item->fresh()->effectiveThumbnail());
        $this->postJson($endpoint, ['cover' => UploadedFile::fake()->image('c.jpg')])->assertOk();
        $third = $item->fresh()->cover_path;
        $this->deleteJson('/api/library/'.$item->id)->assertNoContent();
        $this->assertFalse(Storage::disk('public')->exists($third));
        $this->assertDatabaseHas('books', ['id' => $item->book_id]);
    }

    public function test_guests_and_other_owners_cannot_change_cover(): void
    {
        $item = $this->copy(User::factory()->create());
        $endpoint = '/api/library/'.$item->id.'/cover';
        $this->postJson($endpoint, ['remove_cover' => '1'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson($endpoint, [
            'cover' => UploadedFile::fake()->image('foto.jpg'),
        ])->assertForbidden();
        $this->assertNull($item->fresh()->cover_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_invalid_uploads_preserve_existing_cover_and_activity(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $this->actingAs($owner);
        $endpoint = '/api/library/'.$item->id.'/cover';
        $this->postJson($endpoint, ['cover' => UploadedFile::fake()->image('a.jpg')])->assertOk();
        $path = $item->fresh()->cover_path;
        foreach ([[], ['cover' => UploadedFile::fake()->create('a.txt', 1, 'text/plain')],
            ['cover' => UploadedFile::fake()->image('grande.jpg')->size(2049)],
            ['cover' => UploadedFile::fake()->image('ancha.jpg', 2001, 20)],
            ['remove_cover' => '1', 'cover' => UploadedFile::fake()->image('a.png')]] as $input) {
            $this->postJson($endpoint, $input)->assertUnprocessable()->assertJsonValidationErrors('cover');
            $this->assertSame($path, $item->fresh()->cover_path);
        }
        $this->assertCount(1, Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('activities', 1);
    }

    public function test_database_failure_preserves_previous_file_and_removes_new_upload(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $this->actingAs($owner);
        $endpoint = '/api/library/'.$item->id.'/cover';
        $this->postJson($endpoint, ['cover' => UploadedFile::fake()->image('a.jpg')])->assertOk();
        $path = $item->fresh()->cover_path;
        $this->mock(ActivityRecorder::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('Failure'));
        $this->postJson($endpoint, ['cover' => UploadedFile::fake()->image('b.jpg')])->assertStatus(500);
        $this->assertSame($path, $item->fresh()->cover_path);
        $this->assertSame([$path], Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('activities', 1);
    }
}
