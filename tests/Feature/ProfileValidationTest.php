<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_input_preserves_profile_photo_and_activity(): void
    {
        $disk = Storage::fake('local');
        $photo = UploadedFile::fake()->image('anterior.jpg')
            ->store('profile-photos', 'local');

        $me = User::factory()->create([
            'password' => 'ClaveSegura123',
            'location' => 'CABA',
            'photo_path' => $photo,
        ]);
        $other = User::factory()->create();
        $before = $me->fresh()->getAttributes();
        $input = [
            'name' => $me->name,
            'email' => $me->email,
            'location' => $me->location,
        ];

        $cases = [
            [['name' => ''], 'name'],
            [[
                'email' => $other->email,
                'current_password' => 'ClaveSegura123',
            ], 'email'],
            [['location' => str_repeat('a', 101)], 'location'],
            [['photo' => UploadedFile::fake()->create('archivo.txt')], 'photo'],
            [[
                'photo' => UploadedFile::fake()->image('grande.jpg')->size(2049),
            ], 'photo'],
            [[
                'photo' => UploadedFile::fake()->image('nueva.jpg'),
                'remove_photo' => '1',
            ], 'photo'],
        ];

        foreach ($cases as [$changes, $field]) {
            $this->actingAs($me)->post(
                '/api/profile',
                array_replace($input, $changes),
                ['Accept' => 'application/json']
            )->assertUnprocessable()->assertJsonValidationErrors($field);

            $this->assertSame($before, $me->fresh()->getAttributes());
            $disk->assertExists($photo);
            $this->assertSame([$photo], $disk->allFiles());
            $this->assertDatabaseCount('activities', 0);
        }
    }
}