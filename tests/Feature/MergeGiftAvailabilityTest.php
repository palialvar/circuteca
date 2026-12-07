<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Circulation;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MergeGiftAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    /** Comprueba la conversión, preserva movimientos activos y verifica su restauración real. */
    public function test_legacy_gifts_and_restoration_states_are_merged_without_changing_active_states(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $book = Book::create([
            'identity_key' => 'test:legacy-gift',
            'title' => 'Un libro para compartir',
            'authors' => ['Autora'],
        ]);
        $items = [];
        foreach (LibraryItem::AVAILABILITY_STATUSES as $status) {
            $items[$status] = LibraryItem::create([
                'user_id' => $owner->id,
                'book_id' => $book->id,
                'reading_status' => 'read',
                'availability_status' => $status,
                'rating' => 4.5,
            ]);
        }
        $loan = Circulation::create([
            'user_id' => $owner->id,
            'library_item_id' => $items['loaned']->id,
            'book_id' => $book->id,
            'recipient_name' => 'Una amiga',
            'book_title' => $book->title,
            'type' => 'loan',
            'status' => 'loaned',
            'previous_availability' => 'available_for_gift',
            'started_on' => today()->toDateString(),
        ]);
        $request = BookRequest::create([
            'owner_id' => $owner->id,
            'requester_id' => $reader->id,
            'library_item_id' => $items['reserved']->id,
            'type' => 'gift',
            'status' => 'reserved',
            'previous_availability' => 'available_for_gift',
            'reserved_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_07_120000_merge_gift_only_availability.php');
        $migration->up();
        $migration->up(); // También es seguro ejecutarla sobre datos ya convertidos.

        foreach ($items as $status => $item) {
            $expected = $status === 'available_for_gift' ? 'available_for_loan_and_gift' : $status;
            $this->assertSame($expected, $item->refresh()->availability_status);
            $this->assertSame('read', $item->reading_status);
            $this->assertSame(4.5, $item->rating);
        }
        $this->assertSame('available_for_loan_and_gift', $loan->refresh()->previous_availability);
        $this->assertSame('available_for_loan_and_gift', $request->refresh()->previous_availability);
        $this->assertSame('loaned', $loan->status);
        $this->assertSame('reserved', $request->status);

        $this->actingAs($owner)->patchJson('/api/circulations/'.$loan->id.'/complete', [
            'completed_on' => today()->toDateString(),
        ])->assertOk();
        $this->assertSame('available_for_loan_and_gift', $items['loaned']->refresh()->availability_status);

        $this->actingAs($reader)->patchJson('/api/book-requests/'.$request->id, [
            'action' => 'cancel',
        ])->assertOk();
        $this->assertSame('available_for_loan_and_gift', $items['reserved']->refresh()->availability_status);
        $this->assertSame(0, DB::table('library_items')->where('availability_status', 'available_for_gift')->count());
    }
}
