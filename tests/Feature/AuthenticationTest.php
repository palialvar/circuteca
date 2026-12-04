<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_session_include_only_the_own_profile_photo_url(): void
    {
        $user = User::factory()->create(['photo_path' => 'profile-photos/private.jpg']);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()->assertJsonMissingPath('user.photo_path');

        $url = $response->json('user.photo_url');
        $this->assertStringStartsWith('/api/profile/photo?v=', $url);
        $this->assertStringNotContainsString('private.jpg', $url);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.photo_url', $url);
        $this->postJson('/api/logout')->assertOk();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('user', null);
    }

    public function test_user_can_register_login_and_logout(): void
    {
        $credentials = ['email' => 'ana@example.com', 'password' => 'password123'];

        $this->postJson('/api/register', [
            ...$credentials,
            'name' => 'Ana',
            'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('user.name', 'Ana');
        $this->assertAuthenticated();

        $this->postJson('/api/logout')->assertOk();
        $this->assertGuest();

        $this->postJson('/api/login', [
            'email' => $credentials['email'],
            'password' => 'incorrecta',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest();

        $this->postJson('/api/login', $credentials)->assertOk();
        $this->assertAuthenticated();
        $this->getJson('/api/me')->assertJsonPath('user.email', $credentials['email']);
    }

    public function test_guest_cannot_search_or_logout(): void
    {
        $this->getJson('/api/me')->assertOk()->assertJsonPath('user', null);
        $this->getJson('/api/books/search?q=principito')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();
    }
}
