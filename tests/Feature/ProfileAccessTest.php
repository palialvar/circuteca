<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_profile_endpoints(): void
    {
        foreach ([
            '/api/profile',
            '/api/profile/photo',
            '/api/profile/activities',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertUnauthorized();
        }

        $this->postJson('/api/profile', [])
            ->assertUnauthorized();
    }

    public function test_profile_photo_uses_the_browser_origin_instead_of_the_backend_domain(): void
    {
        $me = User::factory()->create(['photo_path' => 'profile-photos/ejemplo.jpg']);

        $this->actingAs($me)
            ->getJson('https://backend.example.com/api/profile')
            ->assertOk()
            ->assertJsonPath('user.photo_url', '/api/profile/photo?v='.substr(hash('sha256', $me->photo_path), 0, 16));
    }

    public function test_profile_and_feed_belong_only_to_authenticated_user(): void
    {
        $me = User::factory()->create(['name' => 'Ana']);
        $other = User::factory()->create(['name' => 'Otra persona']);

        $mine = $me->activities()->create([
            'type' => 'profile.updated',
            'description' => 'Actualizaste tu perfil.',
        ]);

        $other->activities()->create([
            'type' => 'profile.updated',
            'description' => 'Actividad privada de otra persona.',
        ]);

        $this->actingAs($me)
            ->getJson('/api/profile?user_id=' . $other->id)
            ->assertOk()
            ->assertJsonPath('user.id', $me->id)
            ->assertJsonPath('user.name', 'Ana')
            ->assertJsonPath('user.email', $me->email)
            ->assertJsonPath('statistics.library_total', 0)
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.photo_path');

        $this->getJson('/api/profile/activities?user_id=' . $other->id)
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $mine->id)
            ->assertJsonPath('items.0.description', 'Actualizaste tu perfil.')
            ->assertJsonMissingPath('items.0.metadata');

        $this->getJson('/api/profile/' . $other->id)
            ->assertNotFound();
    }
}
