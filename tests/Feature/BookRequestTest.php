<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class BookRequestTest extends TestCase
{
    use RefreshDatabase;

    private function connect(User $owner, User $reader, string $status = 'accepted'): Friendship
    {
        return Friendship::create([
            'user_low_id' => min($owner->id, $reader->id),
            'user_high_id' => max($owner->id, $reader->id),
            'requested_by_id' => $reader->id, 'status' => $status,
        ]);
    }

    private function item(User $owner, string $status = 'available_for_loan'): LibraryItem
    {
        $book = Book::create(['identity_key' => 'test:request', 'google_volume_id' => 'request-test',
            'title' => 'Un libro para circular', 'authors' => ['Autora'], 'source_url' => 'https://example.com/book']);

        return LibraryItem::create(['user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'read', 'availability_status' => $status]);
    }

    private function send(User $reader, LibraryItem $item, string $type = 'loan'): int
    {
        return $this->actingAs($reader)->postJson("/api/library/{$item->id}/requests", ['type' => $type])
            ->assertCreated()->assertJsonPath('request.status', 'pending')->json('request.id');
    }

    public function test_gift_reservation_contact_is_available_only_to_the_owner_after_acceptance(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $outsider = User::factory()->create();
        $item = $this->item($owner, 'available_for_gift');
        $id = $this->send($reader, $item, 'gift');

        $this->actingAs($owner)->getJson('/api/book-requests')
            ->assertOk()->assertJsonMissingPath('items.0.reservation_contact')
            ->assertDontSee($reader->email);

        $response = $this->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])
            ->assertOk()->assertJsonPath('request.status', 'reserved')
            ->assertJsonPath('request.reservation_contact.email', $reader->email)
            ->assertJsonPath('request.reservation_contact.name', $reader->name);

        $this->assertStringContainsString($reader->email, $response->json('message'));
        $this->assertStringContainsString('Contactalo para coordinar la entrega.', $response->json('message'));

        // Una nueva consulta mantiene el contacto, sin depender del aviso de aceptación.
        $this->getJson('/api/book-requests?direction=incoming')->assertOk()
            ->assertJsonPath('items.0.reservation_contact.email', $reader->email)
            ->assertJsonMissingPath('items.0.person.email')
            ->assertDontSee($owner->email);

        $this->actingAs($reader)->getJson('/api/book-requests?direction=outgoing')
            ->assertOk()->assertJsonMissingPath('items.0.reservation_contact')
            ->assertDontSee($reader->email)->assertDontSee($owner->email);

        $this->actingAs($outsider)->getJson('/api/book-requests?direction=incoming')
            ->assertOk()->assertJsonCount(0, 'items')->assertDontSee($reader->email);
        $this->getJson('/api/book-requests?direction=outgoing')
            ->assertOk()->assertJsonCount(0, 'items')->assertDontSee($reader->email);
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])
            ->assertForbidden()->assertDontSee($reader->email);

        $this->actingAs($reader)->patchJson("/api/book-requests/{$id}", ['action' => 'cancel'])
            ->assertOk()->assertJsonMissingPath('request.reservation_contact')->assertDontSee($reader->email);
        $this->actingAs($owner)->getJson('/api/book-requests')->assertOk()
            ->assertJsonMissingPath('items.0.reservation_contact')->assertDontSee($reader->email);

        auth()->logout();
        $this->getJson('/api/book-requests')->assertUnauthorized()->assertDontSee($reader->email);
    }

    public function test_rejected_cancelled_and_delivered_gifts_do_not_expose_the_contact(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->item($owner, 'available_for_gift');
        $id = $this->send($reader, $item, 'gift');

        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'reject'])
            ->assertOk()->assertJsonMissingPath('request.reservation_contact')->assertDontSee($reader->email);
        $this->getJson('/api/book-requests')->assertOk()->assertDontSee($reader->email);

        $this->send($reader, $item, 'gift');
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'cancel'])
            ->assertOk()->assertJsonMissingPath('request.reservation_contact')->assertDontSee($reader->email);
        $this->getJson('/api/book-requests')->assertOk()->assertDontSee($reader->email);

        $this->send($reader, $item, 'gift');
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $this->postJson("/api/book-requests/{$id}/deliver", [
            'started_on' => now(config('circulation.timezone'))->toDateString(),
        ])->assertOk();
        $this->getJson('/api/book-requests')->assertOk()->assertJsonPath('items.0.status', 'fulfilled')
            ->assertJsonMissingPath('items.0.reservation_contact')->assertDontSee($reader->email);
    }

    public function test_loan_reservations_do_not_include_gift_coordination_contact(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->item($owner);
        $id = $this->send($reader, $item);

        $response = $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])
            ->assertOk()->assertJsonMissingPath('request.reservation_contact')->assertDontSee($reader->email);
        $this->assertStringNotContainsString('Contactalo', $response->json('message'));
        $this->getJson('/api/book-requests')->assertOk()
            ->assertJsonMissingPath('items.0.reservation_contact')->assertDontSee($reader->email);
    }

    public function test_request_reserve_deliver_and_return_reuse_existing_circulation(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->item($owner);
        $id = $this->send($reader, $item);
        $this->assertSame('available_for_loan', $item->fresh()->availability_status);
        $this->getJson("/api/circle/{$owner->id}/books")->assertOk()->assertJsonPath('items.0.request_status', 'pending');
        $this->actingAs($owner)->getJson('/api/book-requests')->assertOk()->assertJsonPath('items.0.id', $id)
            ->assertJsonPath('items.0.person.name', $reader->name)->assertJsonMissing(['email' => $reader->email]);
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $this->assertSame('reserved', $item->fresh()->availability_status);
        $this->assertDatabaseCount('circulations', 0);
        $this->getJson('/api/library')->assertOk()->assertJsonPath('items.0.active_reservation.requester.name', $reader->name);
        $this->actingAs($reader)->getJson("/api/circle/{$owner->id}/books")->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.availability_status', 'reserved')
            ->assertJsonPath('items.0.request_status', 'reserved');
        $this->getJson("/api/circle/{$owner->id}/books?availability=available_for_loan")->assertOk()->assertJsonCount(0, 'items');
        $movement = $this->actingAs($owner)->postJson("/api/book-requests/{$id}/deliver", ['started_on' => now(config('circulation.timezone'))->toDateString()])
            ->assertOk()->assertJsonPath('movement.status', 'loaned')
            ->assertJsonPath('movement.recipient_user_id', $reader->id)
            ->assertJsonPath('movement.previous_availability', 'available_for_loan')->json('movement.id');
        $this->assertDatabaseHas('book_requests', ['id' => $id, 'status' => 'fulfilled', 'circulation_id' => $movement]);
        $this->postJson("/api/book-requests/{$id}/deliver", ['started_on' => now(config('circulation.timezone'))->toDateString()])->assertConflict();
        $this->patchJson("/api/circulations/{$movement}/complete", ['completed_on' => now(config('circulation.timezone'))->toDateString()])->assertOk();
        $this->assertSame('available_for_loan', $item->fresh()->availability_status);
        $this->assertDatabaseCount('circulations', 1);
    }

    public function test_only_one_reservation_is_allowed_and_other_requests_are_closed(): void
    {
        $owner = User::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->connect($owner, $first);
        $this->connect($owner, $second);
        $item = $this->item($owner);
        $id = $this->send($first, $item);
        $this->postJson("/api/library/{$item->id}/requests", ['type' => 'loan'])->assertConflict();
        $other = $this->send($second, $item);
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $this->patchJson("/api/book-requests/{$other}", ['action' => 'accept'])->assertConflict();
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertConflict();
        $this->assertDatabaseHas('book_requests', ['id' => $other, 'status' => 'unavailable']);
        $this->assertSame(1, BookRequest::where('status', 'reserved')->count());
        $this->patchJson("/api/library/{$item->id}", ['availability_status' => 'not_offered'])->assertConflict();
        $this->deleteJson("/api/library/{$item->id}")->assertConflict();
        $this->patchJson("/api/library/{$item->id}", ['reading_status' => 'reading'])->assertOk();
        $this->postJson("/api/library/{$item->id}/circulations", [
            'type' => 'loan', 'recipient_type' => 'external', 'recipient_name' => 'Otra persona',
            'started_on' => now(config('circulation.timezone'))->toDateString(),
        ])->assertConflict();
    }

    public function test_rejection_retry_and_cancellation_restore_availability(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->item($owner);
        $id = $this->send($reader, $item);
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'reject'])->assertOk();
        $this->assertSame($id, $this->send($reader, $item));
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $this->actingAs($reader)->patchJson("/api/book-requests/{$id}", ['action' => 'cancel'])->assertOk();
        $this->assertSame('available_for_loan', $item->fresh()->availability_status);
        $this->assertSame($id, $this->send($reader, $item));
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'cancel'])->assertOk();
        $this->assertSame('available_for_loan', $item->fresh()->availability_status);
        $this->assertDatabaseCount('circulations', 0);
        $this->assertSame($id, $this->send($reader, $item));
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'cancel'])->assertOk();
        $this->assertSame('available_for_loan', $item->fresh()->availability_status);
    }

    public function test_gifts_can_be_reserved_cancelled_and_delivered(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->item($owner, 'available_for_gift');
        $id = $this->send($reader, $item, 'gift');
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'cancel'])->assertOk();
        $this->assertSame('available_for_gift', $item->fresh()->availability_status);
        $this->send($reader, $item, 'gift');
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $this->postJson("/api/book-requests/{$id}/deliver", ['started_on' => now(config('circulation.timezone'))->toDateString()])
            ->assertOk()->assertJsonPath('movement.status', 'delivered');
        $this->assertSame('gifted', $item->fresh()->availability_status);
    }

    public function test_guests_strangers_and_requesters_cannot_manage_owners_requests(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $stranger = User::factory()->create();
        $item = $this->item($owner);
        $this->getJson('/api/book-requests')->assertUnauthorized();
        $this->postJson("/api/library/{$item->id}/requests", ['type' => 'loan'])->assertUnauthorized();
        $this->actingAs($owner)->postJson("/api/library/{$item->id}/requests", ['type' => 'loan'])->assertForbidden();
        $friendship = $this->connect($owner, $reader, 'pending');
        foreach (['pending', 'rejected'] as $status) {
            $friendship->update(['status' => $status]);
            $this->actingAs($reader)->postJson("/api/library/{$item->id}/requests", ['type' => 'loan'])->assertForbidden();
        }
        $friendship->update(['status' => 'accepted']);
        $id = $this->send($reader, $item);
        foreach (['accept', 'reject'] as $action) {
            $this->patchJson("/api/book-requests/{$id}", ['action' => $action])->assertForbidden();
        }
        $this->postJson("/api/book-requests/{$id}/deliver", ['started_on' => now(config('circulation.timezone'))->toDateString()])->assertForbidden();
        $this->actingAs($stranger)->getJson('/api/book-requests')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson('/api/book-requests?direction=outgoing')->assertOk()->assertJsonCount(0, 'items');
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'cancel'])->assertForbidden();
        $friendship->update(['status' => 'rejected']);
        $this->actingAs($owner)->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertForbidden();
        $this->assertSame('available_for_loan', $item->fresh()->availability_status);
    }

    public function test_unavailable_copies_invalid_input_and_invalid_dates_do_not_create_movements(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->item($owner);
        $this->actingAs($reader)->postJson("/api/library/{$item->id}/requests", ['type' => 'gift'])->assertConflict();
        $this->postJson("/api/library/{$item->id}/requests", ['type' => 'other'])->assertUnprocessable();
        $id = $this->send($reader, $item);
        $this->actingAs($owner)->postJson("/api/book-requests/{$id}/deliver", ['started_on' => now(config('circulation.timezone'))->toDateString()])->assertConflict();
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        foreach ([null, now(config('circulation.timezone'))->subDay()->toDateString(), now(config('circulation.timezone'))->addDay()->toDateString(), 'bad-date'] as $date) {
            $this->postJson("/api/book-requests/{$id}/deliver", ['started_on' => $date])->assertUnprocessable();
        }
        $this->assertSame('reserved', $item->fresh()->availability_status);
        $this->assertDatabaseCount('circulations', 0);
        $this->getJson('/api/book-requests?direction=invalid')->assertUnprocessable();
        $this->getJson('/api/book-requests?page=0')->assertUnprocessable();
    }

    public function test_availability_changes_and_manual_loans_close_pending_requests(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->item($owner);
        $id = $this->send($reader, $item);
        $this->actingAs($owner)->patchJson("/api/library/{$item->id}", ['availability_status' => 'not_offered'])->assertOk();
        $this->assertDatabaseHas('book_requests', ['id' => $id, 'status' => 'unavailable']);
        $this->patchJson("/api/library/{$item->id}", ['availability_status' => 'available_for_loan'])->assertOk();
        $this->send($reader, $item);
        $this->actingAs($owner)->postJson("/api/library/{$item->id}/circulations", [
            'type' => 'loan', 'recipient_type' => 'external', 'recipient_name' => 'Externo', 'started_on' => now(config('circulation.timezone'))->toDateString(),
        ])->assertCreated();
        $this->assertDatabaseHas('book_requests', ['id' => $id, 'status' => 'unavailable']);
    }

    public function test_failures_roll_back_request_reservation_and_delivery(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $this->connect($owner, $reader);
        $item = $this->item($owner);
        $event = 'eloquent.creating: '.Activity::class;
        $fail = function (callable $operation) use ($event) {
            Event::listen($event, function () {
                throw new RuntimeException('Simulated storage failure');
            });
            try {
                $operation()->assertStatus(500);
            } finally {
                Event::forget($event);
            }
        };
        $this->actingAs($reader);
        $fail(fn () => $this->postJson("/api/library/{$item->id}/requests", ['type' => 'loan']));
        $this->assertDatabaseCount('book_requests', 0);
        $id = $this->send($reader, $item);
        $this->actingAs($owner);
        $fail(fn () => $this->patchJson("/api/book-requests/{$id}", ['action' => 'accept']));
        $this->assertSame('available_for_loan', $item->fresh()->availability_status);
        $this->assertDatabaseHas('book_requests', ['id' => $id, 'status' => 'pending']);
        $this->patchJson("/api/book-requests/{$id}", ['action' => 'accept'])->assertOk();
        $fail(fn () => $this->postJson("/api/book-requests/{$id}/deliver", ['started_on' => now(config('circulation.timezone'))->toDateString()]));
        $this->assertSame('reserved', $item->fresh()->availability_status);
        $this->assertDatabaseHas('book_requests', ['id' => $id, 'status' => 'reserved']);
        $this->assertDatabaseCount('circulations', 0);
        $fail(fn () => $this->patchJson("/api/book-requests/{$id}", ['action' => 'cancel']));
        $this->assertSame('reserved', $item->fresh()->availability_status);
    }
}
