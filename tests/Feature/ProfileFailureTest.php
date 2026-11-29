<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProfileFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_failure_rolls_back_profile_and_new_photo(): void
    {
        $disk = Storage::fake('local');
        $photo = UploadedFile::fake()->image('anterior.jpg')
            ->store('profile-photos', 'local');

        $me = User::factory()->create([
            'location' => 'CABA',
            'photo_path' => $photo,
        ]);
        $before = $me->fresh()->getAttributes();
        $event = 'eloquent.creating: ' . Activity::class;

        Event::listen($event, function (Activity $activity): void {
            throw new RuntimeException('Fallo simulado de actividad.');
        });

        try {
            $this->actingAs($me)->post('/api/profile', [
                'name' => 'Nombre nuevo',
                'email' => $me->email,
                'location' => 'Rosario',
                'photo' => UploadedFile::fake()->image('nueva.png'),
            ], ['Accept' => 'application/json'])->assertStatus(500);
        } finally {
            Event::forget($event);
        }

        $this->assertSame($before, $me->fresh()->getAttributes());
        $disk->assertExists($photo);
        $this->assertSame([$photo], $disk->allFiles());
        $this->assertDatabaseCount('activities', 0);
    }
}