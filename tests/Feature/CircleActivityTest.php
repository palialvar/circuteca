<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class CircleActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_acceptance_and_both_activities_are_atomic(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        $id = $this->actingAs($sender)
            ->postJson('/api/friendships', ['user_id' => $recipient->id])
            ->assertCreated()->json('id');

        $this->assertDatabaseCount('activities', 0);
        $event = 'eloquent.creating: ' . Activity::class;
        $attempts = 0;

        Event::listen($event, function (Activity $activity) use (&$attempts): void {
            $attempts++;

            if ($attempts === 2) {
                throw new RuntimeException('Fallo simulado en la segunda actividad.');
            }
        });

        try {
            $this->actingAs($recipient)
                ->patchJson("/api/friendships/{$id}/accept")
                ->assertStatus(500);
        } finally {
            Event::forget($event);
        }

        $this->assertDatabaseHas('friendships', ['id' => $id, 'status' => 'pending']);
        $this->assertDatabaseCount('activities', 0);

        $this->patchJson("/api/friendships/{$id}/accept")->assertOk();

        foreach ([$sender, $recipient] as $person) {
            $this->assertSame(1, $person->activities()->count());
            $this->assertSame(
                'circle.connection_accepted',
                $person->activities()->firstOrFail()->type
            );
        }

        $this->patchJson("/api/friendships/{$id}/accept")->assertConflict();
        $this->assertDatabaseCount('activities', 2);
    }
}