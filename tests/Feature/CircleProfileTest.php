<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CircleProfileTest extends TestCase
{
    use RefreshDatabase;

    private function connect(User $viewer, User $member, string $status = 'accepted'): Friendship
    {
        return Friendship::create([
            'user_low_id' => min($viewer->id, $member->id),
            'user_high_id' => max($viewer->id, $member->id),
            'requested_by_id' => $viewer->id,
            'status' => $status,
        ]);
    }

    public function test_profile_photo_and_wishlist_require_accepted_membership(): void
    {
        Storage::fake('local');
        $viewer = User::factory()->create();
        $member = User::factory()->create([
            'location' => 'CABA',
            'photo_path' => UploadedFile::fake()->image('perfil.jpg')
                ->store('profile-photos', 'local'),
        ]);
        $stranger = User::factory()->create();
        $paths = [
            "/api/circle/{$member->id}/profile",
            "/api/circle/{$member->id}/photo",
            "/api/circle/{$member->id}/wishlist",
        ];

        foreach ($paths as $path) {
            $this->getJson($path)->assertUnauthorized();
        }

        $this->actingAs($stranger);
        foreach ($paths as $path) {
            $this->getJson($path)->assertForbidden();
        }

        $friendship = $this->connect($viewer, $member, 'pending');
        $this->actingAs($viewer);
        foreach (['pending', 'rejected'] as $status) {
            $friendship->update(['status' => $status]);
            foreach ($paths as $path) {
                $this->getJson($path)->assertForbidden();
            }
        }

        $friendship->update(['status' => 'accepted']);
        $response = $this->getJson($paths[0])
            ->assertOk()
            ->assertJsonPath('person.id', $member->id)
            ->assertJsonPath('person.name', $member->name)
            ->assertJsonPath('person.location', 'CABA')
            ->assertJsonPath('person.email', $member->email);

        $this->assertSame(['person'], array_keys($response->json()));
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'email', 'location', 'photo_url'],
            array_keys($response->json('person'))
        );
        $photoUrl = $response->json('person.photo_url');
        $this->assertNotNull($photoUrl);
        $this->getJson($photoUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->getJson($paths[2])->assertOk()->assertJsonCount(0, 'items');
        $friendship->update(['status' => 'rejected']);
        foreach ($paths as $path) {
            $this->getJson($path)->assertForbidden();
        }
        $this->getJson($photoUrl)->assertForbidden();
    }

    public function test_missing_or_invalid_photo_does_not_break_the_profile(): void
    {
        $disk = Storage::fake('local');
        $viewer = User::factory()->create();
        $member = User::factory()->create(['photo_path' => null, 'location' => null]);
        $this->connect($viewer, $member);
        $this->actingAs($viewer);

        $this->getJson("/api/circle/{$member->id}/profile")
            ->assertOk()
            ->assertJsonPath('person.photo_url', null)
            ->assertJsonPath('person.location', null);
        $this->getJson("/api/circle/{$member->id}/photo")->assertNotFound();

        $member->update(['photo_path' => 'profile-photos/missing.jpg']);
        $this->getJson("/api/circle/{$member->id}/photo")->assertNotFound();

        $disk->put('profile-photos/not-an-image.txt', 'Not an image');
        $member->update(['photo_path' => 'profile-photos/not-an-image.txt']);
        $this->getJson("/api/circle/{$member->id}/photo")->assertNotFound();
        $this->getJson("/api/circle/{$member->id}/profile")->assertOk();
    }

    public function test_circle_profile_is_read_only(): void
    {
        $viewer = User::factory()->create();
        $member = User::factory()->create();
        $this->connect($viewer, $member);
        $before = $member->fresh()->getAttributes();
        $url = "/api/circle/{$member->id}/profile";

        $this->actingAs($viewer)->postJson($url, ['name' => 'Changed'])
            ->assertStatus(405);
        $this->patchJson($url, ['name' => 'Changed'])->assertStatus(405);
        $this->deleteJson($url)->assertStatus(405);
        $this->assertSame($before, $member->fresh()->getAttributes());
    }
}
