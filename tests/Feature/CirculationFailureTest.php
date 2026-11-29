<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Book;
use App\Models\Circulation;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class CirculationFailureTest extends TestCase
{
    use RefreshDatabase;

    private function failActivity(callable $request): void
    {
        $event = 'eloquent.creating: ' . Activity::class;

        Event::listen($event, function (Activity $activity): void {
            throw new RuntimeException('Fallo simulado de actividad.');
        });

        try {
            $request()->assertStatus(500);
        } finally {
            Event::forget($event);
        }
    }

    public function test_failures_roll_back_start_and_completion(): void
    {
        foreach (['loan', 'gift'] as $type) {
            $owner = User::factory()->create();

            $book = Book::create([
                'identity_key' => 'google:failure-test',
                'google_volume_id' => 'failure-test',
                'title' => 'Libro de prueba',
                'authors' => ['Autora'],
                'source_url' => 'https://example.com/libro',
            ]);

            $item = LibraryItem::create([
                'user_id' => $owner->id,
                'book_id' => $book->id,
                'reading_status' => 'reading',
                'availability_status' => 'available_for_loan',
            ]);

            $this->actingAs($owner);
            $before = $item->fresh()->getAttributes();

            $input = [
                'type' => $type,
                'recipient_type' => 'external',
                'recipient_name' => 'Persona externa',
                'started_on' => now()->subDay()->toDateString(),
            ];

            $this->failActivity(
                fn () => $this->postJson(
                    "/api/library/{$item->id}/circulations",
                    $input
                )
            );

            $this->assertSame($before, $item->fresh()->getAttributes());
            $this->assertSame(0, $item->circulations()->count());
            $this->assertSame(0, $owner->activities()->count());

            $id = $this->postJson(
                "/api/library/{$item->id}/circulations",
                $input
            )->assertCreated()->json('movement.id');

            $activeItem = $item->fresh()->getAttributes();
            $activeMovement = Circulation::findOrFail($id)->getAttributes();

            $this->failActivity(
                fn () => $this->patchJson(
                    "/api/circulations/{$id}/complete",
                    ['completed_on' => now()->toDateString()]
                )
            );

            $this->assertSame($activeItem, $item->fresh()->getAttributes());
            $this->assertSame(
                $activeMovement,
                Circulation::findOrFail($id)->getAttributes()
            );
            $this->assertSame(1, $item->circulations()->count());
            $this->assertSame(1, $owner->activities()->count());
        }
    }
}