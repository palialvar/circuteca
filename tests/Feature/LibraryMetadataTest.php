<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class LibraryMetadataTest extends TestCase
{
    use RefreshDatabase;

    private function copy(User $owner, ?Book $book = null): LibraryItem
    {
        $book ??= Book::create(['identity_key' => 'google:dracula', 'google_volume_id' => 'dracula',
            'title' => 'Vlad III Dracula', 'authors' => [], 'language' => 'es']);

        return LibraryItem::create(['user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'to_read', 'availability_status' => 'available_for_loan_and_gift']);
    }

    public function test_corrections_follow_the_copy_without_changing_other_copies_or_catalog(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $other = $this->copy(User::factory()->create(), $item->book);
        $this->actingAs($owner)->patchJson('/api/library/'.$item->id.'/metadata', [
            'title' => 'Vlad III Drácula', 'language' => 'Español',
        ])->assertOk()->assertJsonPath('book.title', 'Vlad III Drácula')->assertJsonPath('book.language', 'Español');
        $this->getJson('/api/library/'.$item->id)->assertOk()->assertJsonPath('book.title', 'Vlad III Drácula');
        $this->getJson('/api/library')->assertOk()->assertJsonPath('items.0.book.title', 'Vlad III Drácula');
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk()
            ->assertJsonPath('item.book.title', 'Vlad III Drácula')->assertJsonPath('item.book.language', 'Español');
        $this->getJson('/api/public/gifts')->assertOk()->assertJsonFragment(['title' => 'Vlad III Drácula']);
        $this->assertSame('Vlad III Dracula', $item->book->fresh()->title);
        $this->assertSame('es', $item->book->fresh()->language);
        $this->assertNull($other->fresh()->custom_title);
        $this->assertNull($other->fresh()->custom_language);
        // Serializar una copia no altera el modelo compartido en memoria.
        $copy = $item->fresh()->load('book');
        $copy->toArray();
        $this->assertSame('Vlad III Dracula', $copy->book->title);
    }

    public function test_only_the_owner_can_edit_and_validation_preserves_values(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $url = '/api/library/'.$item->id.'/metadata';
        $this->patchJson($url, ['title' => 'Cambio'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->patchJson($url, ['title' => 'Cambio'])->assertForbidden();
        $this->actingAs($owner);
        foreach ([[], ['title' => ' '], ['title' => str_repeat('a', 501)], ['language' => ['es']], ['language' => str_repeat('a', 101)]] as $input) {
            $this->patchJson($url, $input)->assertUnprocessable();
        }
        $this->assertNull($item->fresh()->custom_title);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_editing_one_field_preserves_the_other_and_empty_language_restores_catalog(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $url = '/api/library/'.$item->id.'/metadata';
        $this->actingAs($owner)->patchJson($url, ['title' => 'Drácula'])->assertOk();
        $this->patchJson($url, ['language' => 'Inglés'])->assertOk()
            ->assertJsonPath('book.title', 'Drácula')->assertJsonPath('book.language', 'Inglés');
        $this->patchJson($url, ['language' => null])->assertOk()->assertJsonPath('book.language', 'es');
        $this->patchJson($url, ['title' => 'Drácula'])->assertOk();
        $this->assertDatabaseCount('activities', 3);
    }

    public function test_activity_failure_rolls_back_copy_metadata(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $this->mock(ActivityRecorder::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('Failure'));
        $this->actingAs($owner)->patchJson('/api/library/'.$item->id.'/metadata', ['title' => 'Drácula'])->assertStatus(500);
        $this->assertNull($item->fresh()->custom_title);
    }

    public function test_google_language_is_imported_when_present_and_not_assumed_when_missing(): void
    {
        config(['services.google_books.key' => 'test']);
        Http::fake([
            'www.googleapis.com/books/v1/volumes/english*' => Http::response([
                'id' => 'english', 'volumeInfo' => ['title' => 'Dracula', 'language' => 'en'],
            ]),
            'www.googleapis.com/books/v1/volumes/unknown*' => Http::response([
                'id' => 'unknown', 'volumeInfo' => ['title' => 'Otro libro'],
            ]),
        ]);
        $this->actingAs(User::factory()->create())->postJson('/api/library', [
            'volume_id' => 'english', 'reading_status' => 'to_read',
        ])->assertCreated()->assertJsonPath('book.language', 'en');
        $this->postJson('/api/library', ['volume_id' => 'unknown', 'reading_status' => 'to_read'])
            ->assertCreated()->assertJsonPath('book.language', null);
    }
}
