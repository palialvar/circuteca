<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookRequestDeliveryDateTest extends TestCase
{
    use RefreshDatabase;

    private function reserve(string $type = 'loan'): array
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        Friendship::create([
            'user_low_id' => $owner->id, 'user_high_id' => $reader->id,
            'requested_by_id' => $reader->id, 'status' => 'accepted',
        ]);
        $book = Book::create(['identity_key' => 'manual:date-test', 'title' => 'Libro de prueba', 'authors' => []]);
        $item = LibraryItem::create([
            'user_id' => $owner->id, 'book_id' => $book->id, 'reading_status' => 'read',
            'availability_status' => 'available_for_loan_and_gift',
        ]);
        $id = $this->actingAs($reader)->postJson('/api/library/'.$item->id.'/requests', ['type' => $type])
            ->assertCreated()->json('request.id');
        $this->actingAs($owner)->patchJson('/api/book-requests/'.$id, ['action' => 'accept'])->assertOk();

        return [$item, BookRequest::findOrFail($id)];
    }

    public function test_reservation_date_and_delivery_use_the_same_local_day_after_utc_midnight(): void
    {
        config(['circulation.timezone' => 'America/Argentina/Buenos_Aires']);
        $this->travelTo(Carbon::parse('2026-11-15 00:30:00', 'UTC'));

        foreach (['loan', 'gift'] as $type) {
            [$item, $request] = $this->reserve($type);
            $this->assertSame('2026-11-15', $request->reserved_at->toDateString());
            $this->assertSame('2026-11-14', $request->reservationDate());
            $this->getJson('/api/book-requests')->assertOk()
                ->assertJsonPath('timezone', 'America/Argentina/Buenos_Aires')
                ->assertJsonPath('items.0.reserved_at', '2026-11-14');

            $this->postJson('/api/book-requests/'.$request->id.'/deliver', ['started_on' => '2026-11-14'])
                ->assertOk()->assertJsonPath('movement.type', $type)
                ->assertJsonPath('movement.status', $type === 'loan' ? 'loaned' : 'delivered');
            $this->assertSame('fulfilled', $request->fresh()->status);
            $this->assertSame($type === 'loan' ? 'loaned' : 'gifted', $item->fresh()->availability_status);
        }
    }

    public function test_local_future_and_dates_before_the_local_reservation_are_rejected(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 00:30:00', 'UTC'));
        [$item, $request] = $this->reserve();
        $activityCount = $item->owner->activities()->count();

        foreach (['2026-11-13', '2026-11-15', null, 'invalid'] as $date) {
            $this->postJson('/api/book-requests/'.$request->id.'/deliver', ['started_on' => $date])
                ->assertUnprocessable()->assertJsonValidationErrors('started_on');
            $this->assertSame('reserved', $item->fresh()->availability_status);
            $this->assertSame('reserved', $request->fresh()->status);
        }

        $this->assertDatabaseCount('circulations', 0);
        $this->assertSame($activityCount, $item->owner->activities()->count());
    }

    public function test_delivery_dates_remain_valid_across_a_local_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 00:30:00', 'UTC'));
        [, $request] = $this->reserve();
        $this->travelTo(Carbon::parse('2026-11-15 03:30:00', 'UTC'));

        $this->postJson('/api/book-requests/'.$request->id.'/deliver', ['started_on' => '2026-11-15'])
            ->assertOk();
        $this->assertSame('fulfilled', $request->fresh()->status);
    }
}
