<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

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