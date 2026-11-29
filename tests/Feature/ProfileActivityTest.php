<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_feed_is_private_ordered_and_paginated(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $date = now()->subHour();
        $ids = [];

        for ($number = 1; $number <= 21; $number++) {
            $activity = $me->activities()->create([
                'type' => 'profile.updated',
                'description' => 'Actividad ' . $number,
                'created_at' => $date,
                'updated_at' => $date,
            ]);
            $ids[] = $activity->id;
        }

        $other->activities()->create([
            'type' => 'profile.updated',
            'description' => 'Actividad ajena',
        ]);

        $this->actingAs($me)->getJson('/api/profile/activities')
            ->assertOk()
            ->assertJsonPath('total', 21)
            ->assertJsonPath('page', 1)
            ->assertJsonPath('last_page', 3)
            ->assertJsonCount(10, 'items')
            ->assertJsonPath('items.0.id', $ids[20])
            ->assertJsonPath('items.9.id', $ids[11]);

        $this->getJson('/api/profile/activities?page=2')
            ->assertOk()
            ->assertJsonPath('page', 2)
            ->assertJsonPath('last_page', 3)
            ->assertJsonCount(10, 'items')
            ->assertJsonPath('items.0.id', $ids[10])
            ->assertJsonPath('items.9.id', $ids[1]);

        $this->getJson('/api/profile/activities?page=3')
            ->assertOk()
            ->assertJsonPath('page', 3)
            ->assertJsonPath('last_page', 3)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $ids[0]);

        foreach (['0', '1001', 'texto'] as $page) {
            $this->getJson('/api/profile/activities?page=' . $page)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('page');
        }
    }

    public function test_feed_can_be_empty(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/profile/activities')
            ->assertOk()
            ->assertJsonCount(0, 'items')
            ->assertJsonPath('total', 0);
    }
}
