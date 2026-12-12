<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordRequirementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_rejects_password_without_numbers_without_creating_an_account(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ana', 'email' => 'ana@example.com',
            'terms_accepted' => true,
            'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'La contraseña debe incluir al menos un número.');

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_registration_accepts_a_number_in_any_position(): void
    {
        foreach (['1abcdefg', 'abc1defg', 'abcdefg1'] as $index => $password) {
            $email = 'ana'.$index.'@example.com';
            $this->postJson('/api/register', [
                'name' => 'Ana'.$index, 'email' => $email,
                'terms_accepted' => true,
                'password' => $password, 'password_confirmation' => $password,
            ])->assertCreated();
            $this->assertTrue(Hash::check($password, User::where('email', $email)->firstOrFail()->password));
            $this->postJson('/api/logout')->assertOk();
        }
    }

    public function test_reset_rejects_password_without_number_and_preserves_password_and_token(): void
    {
        $user = User::factory()->create(['password' => 'anterior123']);
        $token = Password::createToken($user);
        $input = ['token' => $token, 'email' => $user->email,
            'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh'];

        $this->postJson('/api/reset-password', $input)->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'La contraseña debe incluir al menos un número.');
        $this->assertTrue(Hash::check('anterior123', $user->fresh()->password));
        $this->assertTrue(Password::tokenExists($user, $token));

        $this->postJson('/api/reset-password', array_replace($input, [
            'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1',
        ]))->assertOk();
        $this->assertTrue(Hash::check('abcdefgh1', $user->fresh()->password));
    }

    public function test_admin_creation_requires_a_number_too(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->postJson('/api/admin/users', [
            'name' => 'Ana', 'email' => 'ana@example.com', 'is_admin' => false,
            'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_existing_password_without_numbers_can_still_login(): void
    {
        $user = User::factory()->create(['password' => 'abcdefgh']);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'abcdefgh'])->assertOk();
        $this->assertAuthenticatedAs($user);
    }
}
