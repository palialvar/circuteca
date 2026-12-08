<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class LibrarySynopsisTest extends TestCase
{
    use RefreshDatabase;

    private function copy(User $owner, ?Book $book = null): LibraryItem
    {
        $book ??= Book::create([
            'identity_key' => 'manual:test', 'title' => 'Libro manual',
            'authors' => [], 'description' => null,
        ]);

        return LibraryItem::create([
            'user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'to_read', 'availability_status' => 'available_for_gift',
        ]);
    }

    public function test_owner_can_add_edit_and_clear_synopsis_without_changing_shared_book(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $other = $this->copy(User::factory()->create(), $item->book);
        $second = $this->copy($owner, $item->book);
        $this->actingAs($owner);
        $endpoint = '/api/library/'.$item->id.'/synopsis';
        $this->patchJson($endpoint, ['synopsis' => 'Primera sinopsis.'])
            ->assertOk()->assertJsonPath('synopsis', 'Primera sinopsis.');
        $this->getJson('/api/library/'.$item->id)->assertOk()->assertJsonPath('synopsis', 'Primera sinopsis.');
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk()->assertJsonPath('item.book.description', 'Primera sinopsis.');
        $this->assertNull($other->fresh()->synopsis);
        $this->assertNull($second->fresh()->synopsis);
        $this->assertNull($item->book->fresh()->description);
        $this->patchJson($endpoint, ['synopsis' => '<p>Sinopsis corregida.</p>'])
            ->assertOk()->assertJsonPath('synopsis', 'Sinopsis corregida.');
        $this->patchJson($endpoint, ['synopsis' => ''])->assertOk()->assertJsonPath('synopsis', '');
        $this->assertDatabaseCount('activities', 3);
        $this->assertSame('to_read', $item->fresh()->reading_status);
        $this->assertSame('available_for_gift', $item->fresh()->availability_status);
    }

    public function test_existing_synopses_are_decoded_without_rewriting_stored_data(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $item->book->update(['description' => 'Una &quot;historia&quot; &amp; más.']);
        $this->actingAs($owner)->getJson('/api/library/'.$item->id)->assertOk()
            ->assertJsonPath('book.description', 'Una "historia" & más.');
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk()
            ->assertJsonPath('item.book.description', 'Una "historia" & más.');
        $this->assertSame('Una &quot;historia&quot; &amp; más.', $item->book->fresh()->getRawOriginal('description'));
        $item->synopsis = 'Mi &quot;sinopsis&quot;';
        $item->save();
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk()
            ->assertJsonPath('item.book.description', 'Mi "sinopsis"');
        $this->getJson('/api/library/'.$item->id)->assertOk()->assertJsonPath('synopsis', 'Mi "sinopsis"');
    }

    public function test_guests_and_other_users_cannot_edit_synopsis(): void
    {
        $item = $this->copy(User::factory()->create());
        $endpoint = '/api/library/'.$item->id.'/synopsis';
        $this->patchJson($endpoint, ['synopsis' => 'Cambio'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->patchJson($endpoint, ['synopsis' => 'Cambio'])->assertForbidden();
        $this->assertNull($item->fresh()->synopsis);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_invalid_input_preserves_synopsis_and_same_text_does_not_duplicate_activity(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $this->actingAs($owner);
        $endpoint = '/api/library/'.$item->id.'/synopsis';
        $this->patchJson($endpoint, ['synopsis' => 'Texto'])->assertOk();
        foreach ([[], ['synopsis' => ['invalid']], ['synopsis' => str_repeat('a', 20001)]] as $input) {
            $this->patchJson($endpoint, $input)->assertUnprocessable()->assertJsonValidationErrors('synopsis');
            $this->assertSame('Texto', $item->fresh()->synopsis);
        }
        $this->patchJson($endpoint, ['synopsis' => 'Texto'])->assertOk();
        $this->assertDatabaseCount('activities', 1);
    }

    public function test_storage_failure_rolls_back_synopsis_change(): void
    {
        $owner = User::factory()->create();
        $item = $this->copy($owner);
        $this->mock(ActivityRecorder::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('Failure'));
        $this->actingAs($owner)->patchJson('/api/library/'.$item->id.'/synopsis', ['synopsis' => 'Cambio'])
            ->assertStatus(500);
        $this->assertNull($item->fresh()->synopsis);
        $this->assertDatabaseCount('activities', 0);
    }
}
