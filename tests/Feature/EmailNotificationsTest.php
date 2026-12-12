<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use App\Notifications\BookRequestReceivedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\WelcomeNotification;
use App\Services\BookRequestService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class EmailNotificationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Sin transacción exterior: comprobamos commits reales y usamos solo SQLite en memoria.
        // Las migraciones históricas de traslado de datos no admiten migrate:rollback.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
        });
        config(['queue.default' => 'database', 'mail.default' => 'array',
            'frontend.url' => 'http://127.0.0.1:5173']);
    }

    private function transport(): ArrayTransport
    {
        return Mail::mailer()->getSymfonyTransport();
    }

    private function work(): void
    {
        $job = Queue::connection()->pop();
        $this->assertNotNull($job);
        $job->fire();
        $job->delete();
    }

    /** Comprueba la marca y los enlaces sin depender del CSS del frontend. */
    private function assertCircutecaDesign(string $html): void
    {
        $this->assertStringContainsString('http://127.0.0.1:5173/logo.png', $html);
        $this->assertStringContainsString('alt="Circuteca"', $html);
        $this->assertStringContainsString('background-color:#FAF7F0', $html);
        $this->assertStringContainsString('background-color:#4A5E2D', $html);
        $this->assertStringContainsString('Si no podés abrir', $html);
    }

    private function item(User $owner, string $availability): LibraryItem
    {
        $book = Book::create(['identity_key' => 'test:email', 'title' => 'Un libro para compartir', 'authors' => ['Autora']]);

        return LibraryItem::create(['user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'read', 'availability_status' => $availability]);
    }

    public function test_welcome_is_queued_only_after_successful_registration_and_rendered_in_spanish(): void
    {
        $this->postJson('/api/register', [])->assertUnprocessable();
        $this->assertDatabaseCount('jobs', 0);

        $this->postJson('/api/register', ['name' => 'Ana', 'email' => 'ana@example.com', 'terms_accepted' => true,
            'password' => 'Clave1234', 'password_confirmation' => 'Clave1234'])->assertCreated();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertCount(0, $this->transport()->messages());

        $this->work();
        $message = $this->transport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('ana@example.com', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('Circuteca', $message->getSubject());
        $this->assertStringContainsString('Tu cuenta de Circuteca', $message->getHtmlBody());
        $this->assertStringContainsString('http://127.0.0.1:5173/biblioteca', $message->getHtmlBody());
        $this->assertStringContainsString('Si no podés abrir', $message->getTextBody());
        $this->assertCircutecaDesign($message->getHtmlBody());
    }

    public function test_each_loan_or_gift_request_notifies_only_its_owner_and_duplicates_do_not_queue_email(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        Friendship::create(['user_low_id' => min($owner->id, $reader->id),
            'user_high_id' => max($owner->id, $reader->id), 'requested_by_id' => $reader->id, 'status' => 'accepted']);
        $item = $this->item($owner, 'available_for_loan_and_gift');

        foreach (['loan', 'gift'] as $type) {
            $this->actingAs($reader)->postJson('/api/library/'.$item->id.'/requests', ['type' => $type])->assertCreated();
            $this->assertDatabaseCount('jobs', 1);
            $this->postJson('/api/library/'.$item->id.'/requests', ['type' => $type])->assertConflict();
            $this->assertDatabaseCount('jobs', 1);
            $this->work();
        }

        $messages = $this->transport()->messages();
        $this->assertCount(2, $messages);
        foreach ($messages as $sent) {
            $message = $sent->getOriginalMessage();
            $this->assertSame($owner->email, $message->getTo()[0]->getAddress());
            $this->assertStringContainsString($reader->name, $message->getTextBody());
            $this->assertStringContainsString('Un libro para compartir', $message->getTextBody());
            $this->assertStringContainsString('http://127.0.0.1:5173/circulo', $message->getTextBody());
            $this->assertStringNotContainsString($reader->email, $message->getTextBody());
            $this->assertCircutecaDesign($message->getHtmlBody());
        }
        $this->assertStringContainsString('préstamo', $messages[0]->getOriginalMessage()->getSubject());
        $this->assertStringContainsString('regalo', $messages[1]->getOriginalMessage()->getSubject());
    }

    public function test_rolled_back_requests_leave_neither_a_request_nor_an_email_job(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->item($owner, 'available_for_gift');

        DB::beginTransaction();
        app(BookRequestService::class)->create($reader, $item, 'gift');
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();

        $this->assertDatabaseCount('book_requests', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_canceled_requests_and_inactive_accounts_are_not_emailed(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $item = $this->item($owner, 'available_for_gift');
        $request = app(BookRequestService::class)->create($reader, $item, 'gift');
        $request->update(['status' => 'cancelled']);
        $this->work();
        $this->assertCount(0, $this->transport()->messages());

        $request->update(['status' => 'pending']);
        $owner->forceFill(['is_active' => false])->save();
        $this->assertFalse((new BookRequestReceivedNotification($request->id))->shouldSend($owner, 'mail'));
        $this->assertFalse((new WelcomeNotification($owner->email))->shouldSend($owner, 'mail'));
    }

    public function test_password_reset_is_queued_encrypted_and_keeps_the_frontend_token_link(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
        $payload = json_decode(DB::table('jobs')->sole()->payload, true);
        $this->assertIsString($payload['data']['command']);
        $this->assertStringNotContainsString('ResetPasswordNotification', $payload['data']['command']);

        $this->work();
        $message = $this->transport()->messages()->sole()->getOriginalMessage();
        $this->assertSame($user->email, $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('http://127.0.0.1:5173/restablecer-contrasena?', $message->getTextBody());
        $this->assertStringContainsString('token=', $message->getTextBody());
        $this->assertStringContainsString('solo puede utilizarse una vez', $message->getTextBody());
        $this->assertCircutecaDesign($message->getHtmlBody());
    }

    public function test_email_design_escapes_user_content_and_uses_the_public_frontend_logo(): void
    {
        config(['frontend.url' => 'https://circuteca.com.ar/']);
        $user = new User(['name' => '<script>alert("nombre")</script>', 'email' => 'ana@example.com']);
        $html = (string) (new WelcomeNotification($user->email))->toMail($user)->render();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('https://circuteca.com.ar/logo.png', $html);
        $this->assertStringContainsString('https://circuteca.com.ar/biblioteca', $html);
        $this->assertStringNotContainsString('127.0.0.1', $html);
    }

    public function test_used_expired_or_readdressed_reset_tokens_are_not_emailed(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $notification = new ResetPasswordNotification($token, $user->email);
        $this->assertTrue($notification->shouldSend($user, 'mail'));
        $user->email = 'otra@example.com';
        $this->assertFalse($notification->shouldSend($user, 'mail'));
        $user->refresh();
        $this->travel(61)->minutes();
        $this->assertFalse($notification->shouldSend($user, 'mail'));
        $this->travelBack();
        Password::deleteToken($user);
        $this->assertFalse($notification->shouldSend($user, 'mail'));
    }

    public function test_mail_failure_occurs_in_the_worker_after_the_account_is_already_created(): void
    {
        $this->postJson('/api/register', ['name' => 'Ana', 'email' => 'ana@example.com', 'terms_accepted' => true,
            'password' => 'Clave1234', 'password_confirmation' => 'Clave1234'])->assertCreated();

        Event::listen(MessageSending::class, fn () => throw new RuntimeException('Proveedor no disponible.'));
        try {
            $this->artisan('queue:work', ['--once' => true, '--tries' => 3])->assertSuccessful();
        } finally {
            Event::forget(MessageSending::class);
        }

        $this->assertDatabaseHas('users', ['email' => 'ana@example.com']);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame(1, DB::table('jobs')->sole()->attempts);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertCount(0, $this->transport()->messages());
    }
}
