<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_photo_can_be_uploaded_replaced_and_removed_privately(): void
    {
        $disk = Storage::fake('local');

        $me = User::factory()->create();
        $other = User::factory()->create();
        $headers = ['Accept' => 'application/json'];
        $input = ['name' => $me->name, 'email' => $me->email];

        $firstResponse = $this->actingAs($me)->post('/api/profile', [
            ...$input,
            'photo' => UploadedFile::fake()->image('primera.jpg'),
        ], $headers)->assertOk();

        $firstPath = $me->fresh()->photo_path;
        $this->assertNotNull($firstPath);
        $disk->assertExists($firstPath);
        $firstUrl = $firstResponse->json('user.photo_url');
        $this->assertStringStartsWith('/api/profile/photo?v=', $firstUrl);
        $this->actingAs($me->fresh())->getJson('/api/me')->assertOk()->assertJsonPath('user.photo_url', $firstUrl)
            ->assertJsonMissingPath('user.photo_path');

        $this->actingAs($me->fresh())->getJson('/api/profile/photo')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($other)
            ->getJson('/api/profile/photo?user_id=' . $me->id)
            ->assertNotFound();

        $secondResponse = $this->actingAs($me->fresh())->post('/api/profile', [
            ...$input,
            'photo' => UploadedFile::fake()->image('segunda.png'),
        ], $headers)->assertOk();

        $secondPath = $me->fresh()->photo_path;
        $this->assertNotNull($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        $disk->assertMissing($firstPath);
        $disk->assertExists($secondPath);
        $this->assertNotSame($firstUrl, $secondResponse->json('user.photo_url'));

        $this->actingAs($me->fresh())->getJson('/api/profile/photo')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->post('/api/profile', [
            ...$input,
            'remove_photo' => '1',
        ], $headers)->assertOk()->assertJsonPath('user.photo_url', null);

        $this->assertNull($me->fresh()->photo_path);
        $disk->assertMissing($secondPath);
        $this->actingAs($me->fresh())
            ->getJson('/api/profile/photo')->assertNotFound();
        $this->assertSame(3, $me->activities()->count());
    }
}
