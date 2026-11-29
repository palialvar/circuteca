<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Book;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ImageStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_covers_use_the_selected_disk_and_its_public_url(): void
    {
        config(['filesystems.book_covers_disk' => 'covers_test']);
        $disk = Storage::fake('covers_test', ['url' => 'https://covers.example.test']);
        $oldDisk = Storage::fake('public');
        $owner = User::factory()->create();

        $response = $this->actingAs($owner)->post('/api/library/manual', [
            'title' => 'Portada configurable',
            'reading_status' => 'to_read',
            'cover' => UploadedFile::fake()->image('portada.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $path = Book::findOrFail($response->json('book_id'))->getRawOriginal('thumbnail');
        $disk->assertExists($path);
        $this->assertSame([], $oldDisk->allFiles());
        $response->assertJsonPath('book.thumbnail', 'https://covers.example.test/'.$path);
        $this->assertStringStartsWith('book-covers/', $path);

        $external = new Book(['thumbnail' => 'https://books.google.com/portada.jpg']);
        $this->assertSame('https://books.google.com/portada.jpg', $external->thumbnail);
        $this->assertNull((new Book)->thumbnail);
    }

    public function test_private_photos_stream_without_a_local_path_and_keep_circle_authorization(): void
    {
        config(['filesystems.profile_photos_disk' => 'photos_test']);
        $disk = Storage::fake('photos_test');
        $oldDisk = Storage::fake('local');
        $owner = User::factory()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($owner)->post('/api/profile', [
            'name' => $owner->name,
            'email' => $owner->email,
            'photo' => UploadedFile::fake()->image('foto.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $path = $owner->fresh()->photo_path;
        $disk->assertExists($path);
        $this->assertSame([], $oldDisk->allFiles());
        $contents = $disk->get($path);

        // Un almacenamiento remoto no ofrece una ruta física utilizable.
        $remote = Mockery::mock(FilesystemAdapter::class, [
            $disk->getDriver(), $disk->getAdapter(), $disk->getConfig(),
        ])->makePartial();
        $remote->shouldReceive('path')->never();
        Storage::set('photos_test', $remote);

        $response = $this->actingAs($owner->fresh())->get('/api/profile/photo')
            ->assertOk()
            ->assertStreamedContent($contents)
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->actingAs($stranger)->getJson('/api/circle/'.$owner->id.'/photo')->assertForbidden();
        $this->getJson('/api/profile/photo?user_id='.$owner->id)->assertNotFound();

        $relationship = Friendship::create([
            'user_low_id' => min($owner->id, $friend->id),
            'user_high_id' => max($owner->id, $friend->id),
            'requested_by_id' => $friend->id,
            'status' => 'pending',
        ]);
        $this->actingAs($friend)->getJson('/api/circle/'.$owner->id.'/photo')->assertForbidden();
        $relationship->update(['status' => 'accepted']);
        $this->get('/api/circle/'.$owner->id.'/photo')->assertOk()->assertStreamedContent($contents);
        $this->getJson('/api/circle/'.$owner->id.'/profile')
            ->assertOk()->assertJsonMissingPath('person.photo_path');
    }

    public function test_replacement_and_removal_use_the_selected_private_disk(): void
    {
        config(['filesystems.profile_photos_disk' => 'photos_test']);
        $disk = Storage::fake('photos_test');
        $owner = User::factory()->create();
        $input = ['name' => $owner->name, 'email' => $owner->email];
        $this->actingAs($owner);

        $this->post('/api/profile', [...$input, 'photo' => UploadedFile::fake()->image('primera.jpg')],
            ['Accept' => 'application/json'])->assertOk();
        $first = $owner->fresh()->photo_path;
        $this->post('/api/profile', [...$input, 'photo' => UploadedFile::fake()->image('segunda.jpg')],
            ['Accept' => 'application/json'])->assertOk();
        $second = $owner->fresh()->photo_path;
        $disk->assertMissing($first);
        $disk->assertExists($second);

        $this->post('/api/profile', [...$input, 'remove_photo' => '1'],
            ['Accept' => 'application/json'])->assertOk();
        $disk->assertMissing($second);
        $this->assertNull($owner->fresh()->photo_path);
    }

    public function test_failed_database_operation_cleans_the_new_photo_on_the_selected_disk(): void
    {
        config(['filesystems.profile_photos_disk' => 'photos_test']);
        $disk = Storage::fake('photos_test');
        $previous = UploadedFile::fake()->image('anterior.jpg')->store('profile-photos', 'photos_test');
        $owner = User::factory()->create(['photo_path' => $previous]);
        $event = 'eloquent.creating: '.Activity::class;
        Event::listen($event, function (): void {
            throw new RuntimeException('Fallo de prueba.');
        });

        try {
            $this->actingAs($owner)->post('/api/profile', [
                'name' => $owner->name,
                'email' => $owner->email,
                'photo' => UploadedFile::fake()->image('nueva.jpg'),
            ], ['Accept' => 'application/json'])->assertStatus(500);
        } finally {
            Event::forget($event);
        }

        $this->assertSame($previous, $owner->fresh()->photo_path);
        $this->assertSame([$previous], $disk->allFiles());
    }

    public function test_private_photos_reject_a_known_public_disk(): void
    {
        $disk = Storage::fake('public');
        config(['filesystems.profile_photos_disk' => 'public']);
        $owner = User::factory()->create();

        $this->actingAs($owner)->post('/api/profile', [
            'name' => $owner->name,
            'email' => $owner->email,
            'photo' => UploadedFile::fake()->image('privada.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(500);

        $this->assertNull($owner->fresh()->photo_path);
        $this->assertSame([], $disk->allFiles());
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_s3_adapter_can_be_created_without_contacting_a_cloud_account(): void
    {
        $disk = Storage::build([
            'driver' => 's3',
            'key' => 'testing',
            'secret' => 'testing',
            'region' => 'auto',
            'bucket' => 'private-test',
            'endpoint' => 'https://storage.example.test',
            'use_path_style_endpoint' => true,
        ]);

        $this->assertInstanceOf(AwsS3V3Adapter::class, $disk);
    }
}
