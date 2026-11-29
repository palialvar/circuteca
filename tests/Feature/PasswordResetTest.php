<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification as ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        config([
            'frontend.url' => 'http://127.0.0.1:5173',
        ]);
    }

    private function createUser(): User
    {
        return User::factory()->create([
            'email' => 'ana@example.com',
            'password' => 'anterior123',
        ]);
    }

    private function resetInput(User $user, string $token): array
    {
        return [
            'email' => $user->email,
            'token' => $token,
            'password' => 'nueva456789',
            'password_confirmation' => 'nueva456789',
        ];
    }

    public function test_request_does_not_reveal_registered_emails(): void
    {
        $user = $this->createUser();

        $registered = $this->postJson('/api/forgot-password', [
            'email' => ' ANA@EXAMPLE.COM ',
        ])->assertOk();

        $unknown = $this->postJson('/api/forgot-password', [
            'email' => 'noexiste@example.com',
        ])->assertOk();

        $repeated = $this->postJson('/api/forgot-password', [
            'email' => $user->email,
        ])->assertOk();

        $this->assertSame($registered->json(), $unknown->json());
        $this->assertSame($registered->json(), $repeated->json());

        Notification::assertSentToTimes($user, ResetPassword::class, 1);

        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function ($notification) use ($user) {
                $url = $notification->toMail($user)->actionUrl;
                $parts = parse_url($url);
                parse_str($parts['query'], $query);

                $this->assertSame('127.0.0.1', $parts['host']);
                $this->assertSame(5173, $parts['port']);
                $this->assertSame(
                    '/restablecer-contrasena',
                    $parts['path']
                );
                $this->assertSame($user->email, $query['email']);
                $this->assertSame($notification->token, $query['token']);

                $storedToken = DB::table('password_reset_tokens')
                    ->where('email', $user->email)
                    ->value('token');

                $this->assertNotSame($notification->token, $storedToken);

                return true;
            }
        );
    }

    public function test_reset_rejects_old_password_and_used_token(): void
    {
        $user = $this->createUser();
        $oldRememberToken = $user->remember_token;
        $token = Password::createToken($user);
        $input = $this->resetInput($user, $token);

        $this->postJson('/api/reset-password', $input)->assertOk();
        $this->assertGuest();

        $user->refresh();

        $this->assertTrue(Hash::check('nueva456789', $user->password));
        $this->assertFalse(Hash::check('anterior123', $user->password));
        $this->assertNotSame($oldRememberToken, $user->remember_token);

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $user->email,
        ]);

        $this->postJson('/api/reset-password', $input)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'anterior123',
        ])->assertUnprocessable();

        $this->assertGuest();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'nueva456789',
        ])->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_expired_token_does_not_change_password(): void
    {
        $user = $this->createUser();
        $token = Password::createToken($user);

        $minutes = config('auth.passwords.users.expire') + 1;
        $this->travel($minutes)->minutes();

        try {
            $this->postJson(
                '/api/reset-password',
                $this->resetInput($user, $token)
            )->assertUnprocessable()
                ->assertJsonValidationErrors('email');

            $this->assertTrue(
                Hash::check('anterior123', $user->fresh()->password)
            );
        } finally {
            $this->travelBack();
        }
    }

    public function test_invalid_token_or_wrong_email_is_rejected(): void
    {
        $user = $this->createUser();
        $other = User::factory()->create();
        $originalPassword = $user->password;
        $otherPassword = $other->password;
        $token = Password::createToken($user);

        $this->postJson(
            '/api/reset-password',
            $this->resetInput($user, 'token-invalido')
        )->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson(
            '/api/reset-password',
            $this->resetInput($other, $token)
        )->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame($originalPassword, $user->fresh()->password);
        $this->assertSame($otherPassword, $other->fresh()->password);
        $this->assertTrue(Password::tokenExists($user, $token));
    }

    public function test_validation_preserves_password_and_token(): void
    {
        $user = $this->createUser();
        $token = Password::createToken($user);
        $input = $this->resetInput($user, $token);

        $this->postJson('/api/forgot-password', [
            'email' => 'email-invalido',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/reset-password', [
            ...$input,
            'password_confirmation' => 'otra-contrasena',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->postJson('/api/reset-password', [
            ...$input,
            'password' => '123',
            'password_confirmation' => '123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->postJson('/api/reset-password', [
            ...$input,
            'token' => '',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $this->assertTrue(
            Hash::check('anterior123', $user->fresh()->password)
        );
        $this->assertTrue(Password::tokenExists($user, $token));
        Notification::assertNothingSent();
    }

    public function test_reset_requests_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/forgot-password', [
                'email' => 'noexiste@example.com',
            ])->assertOk();
        }

        $this->postJson('/api/forgot-password', [
            'email' => 'noexiste@example.com',
        ])->assertTooManyRequests();
    }

    public function test_reset_removes_only_the_users_database_sessions(): void
    {
        config(['session.driver' => 'database']);

        $user = $this->createUser();
        $other = User::factory()->create();

        foreach ([
            ['id' => 'sesion-propia', 'user_id' => $user->id],
            ['id' => 'sesion-ajena', 'user_id' => $other->id],
        ] as $session) {
            DB::table('sessions')->insert([
                ...$session,
                'payload' => base64_encode(serialize([])),
                'last_activity' => time(),
            ]);
        }

        $token = Password::createToken($user);

        $this->postJson(
            '/api/reset-password',
            $this->resetInput($user, $token)
        )->assertOk();

        $this->assertDatabaseMissing('sessions', [
            'id' => 'sesion-propia',
        ]);

        $this->assertDatabaseHas('sessions', [
            'id' => 'sesion-ajena',
            'user_id' => $other->id,
        ]);
    }
}
