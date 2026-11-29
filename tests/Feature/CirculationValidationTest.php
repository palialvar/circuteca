<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CirculationValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_inputs_preserve_the_item_and_movement(): void
    {
        $owner = User::factory()->create();

        $book = Book::create([
            'identity_key' => 'google:validation-test',
            'google_volume_id' => 'validation-test',
            'title' => 'Libro de prueba',
            'authors' => ['Autora'],
            'source_url' => 'https://example.com/libro',
        ]);

        $item = LibraryItem::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'reading_status' => 'reading',
            'availability_status' => 'not_offered',
        ]);

        $this->actingAs($owner);
        $before = $item->fresh()->getAttributes();

        $input = [
            'type' => 'loan',
            'recipient_type' => 'external',
            'recipient_name' => 'Persona externa',
            'started_on' => now()->subDay()->toDateString(),
        ];

        $cases = [
            [['type' => 'invalid'], 'type'],
            [['recipient_type' => 'invalid'], 'recipient_type'],
            [['recipient_name' => ''], 'recipient_name'],
            [['recipient_name' => str_repeat('a', 101)], 'recipient_name'],
            [[
                'recipient_type' => 'circle',
                'recipient_name' => null,
            ], 'recipient_user_id'],
            [['started_on' => null], 'started_on'],
            [['started_on' => '2026-02-31'], 'started_on'],
            [[
                'started_on' => now()->addDay()->toDateString(),
            ], 'started_on'],
        ];

        foreach ($cases as [$changes, $field]) {
            $this->postJson(
                "/api/library/{$item->id}/circulations",
                array_replace($input, $changes)
            )->assertUnprocessable()->assertJsonValidationErrors($field);

            $this->assertSame($before, $item->fresh()->getAttributes());
            $this->assertDatabaseCount('circulations', 0);
            $this->assertDatabaseCount('activities', 0);
        }

        $id = $this->postJson(
            "/api/library/{$item->id}/circulations",
            $input
        )->assertCreated()->json('movement.id');

        $loanState = $item->fresh()->getAttributes();

        foreach ([
            null,
            'fecha-invalida',
            now()->subDays(2)->toDateString(),
            now()->addDay()->toDateString(),
        ] as $date) {
            $this->patchJson("/api/circulations/{$id}/complete", [
                'completed_on' => $date,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('completed_on');

            $this->assertSame($loanState, $item->fresh()->getAttributes());
            $this->assertDatabaseHas('circulations', [
                'id' => $id,
                'status' => 'loaned',
                'completed_on' => null,
            ]);
            $this->assertDatabaseCount('activities', 1);
        }
    }
}