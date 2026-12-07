<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class MessageImagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.chat_images_disk' => 'local']);
        Storage::fake('local');
    }

    private function chat(): array
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $conversation = Conversation::query()->create(['user_low_id' => $sender->id, 'user_high_id' => $recipient->id]);
        $this->actingAs($sender);
        return [$sender, $recipient, $conversation];
    }

    public function test_images_are_optimized_and_only_participants_can_read_them(): void
    {
        [$sender, $recipient, $chat] = $this->chat();
        $result = $this->post('/api/conversations/'.$chat->id.'/messages', [
            'client_id' => (string) Str::uuid(),
            'image' => UploadedFile::fake()->image('foto.jpg', 2000, 1000),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('message.body', '');
        $message = Message::query()->firstOrFail();
        $url = $result->json('message.image_url');
        $this->assertSame('/api/messages/'.$message->id.'/image', $url);
        $bytes = Storage::disk('local')->get($message->image_path);
        $dimensions = getimagesizefromstring($bytes);
        $this->assertSame([1600, 800], [$dimensions[0], $dimensions[1]]);
        $this->assertLessThanOrEqual(500 * 1024, strlen($bytes));
        $this->assertSame('image/webp', $dimensions['mime']);
        $this->assertStringNotContainsString($message->image_path, $result->getContent());
        $this->actingAs($recipient)->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/conversations/'.$chat->id.'/messages')->assertOk()->assertJsonPath('items.0.image_url', $url);
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
        auth()->forgetGuards();
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_retry_keeps_the_original_attachment_and_does_not_store_another_file(): void
    {
        [, , $chat] = $this->chat();
        $input = ['client_id' => (string) Str::uuid(), 'body' => 'Mirá esta portada'];
        $url = '/api/conversations/'.$chat->id.'/messages';
        $this->post($url, [...$input, 'image' => UploadedFile::fake()->image('primera.png')], ['Accept' => 'application/json'])->assertCreated();
        $path = Message::query()->firstOrFail()->image_path;
        $this->post($url, [...$input, 'image' => UploadedFile::fake()->image('segunda.jpg')], ['Accept' => 'application/json'])->assertOk();
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame([$path], Storage::disk('local')->allFiles('chat-images'));
    }

    public function test_invalid_uploads_and_empty_messages_do_not_leave_files_or_messages(): void
    {
        [, , $chat] = $this->chat();
        $url = '/api/conversations/'.$chat->id.'/messages';
        foreach ([
            UploadedFile::fake()->create('texto.jpg', 1, 'text/plain'),
            UploadedFile::fake()->image('grande.jpg')->size(8193),
            UploadedFile::fake()->image('ancha.jpg', 6001, 1),
            UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ] as $file) {
            $this->post($url, ['client_id' => (string) Str::uuid(), 'image' => $file], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        $this->postJson($url, ['client_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->assertDatabaseCount('messages', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_unauthorized_or_inactive_recipient_cannot_receive_an_attachment(): void
    {
        [$sender, $recipient, $chat] = $this->chat();
        $input = ['client_id' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('foto.png')];
        $url = '/api/conversations/'.$chat->id.'/messages';
        $this->actingAs(User::factory()->create())->post($url, $input, ['Accept' => 'application/json'])->assertNotFound();
        $recipient->forceFill(['is_active' => false])->save();
        $this->actingAs($sender)->post($url, $input, ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('messages', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_failed_database_write_removes_the_uploaded_image(): void
    {
        [, , $chat] = $this->chat();
        Message::creating(function () { throw new RuntimeException('Fallo de escritura simulado'); });
        try {
            $this->post('/api/conversations/'.$chat->id.'/messages', [
                'client_id' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('foto.png'),
            ], ['Accept' => 'application/json'])->assertStatus(500);
            $this->assertDatabaseCount('messages', 0);
            $this->assertSame([], Storage::disk('local')->allFiles());
        } finally {
            Message::flushEventListeners();
        }
    }
}
