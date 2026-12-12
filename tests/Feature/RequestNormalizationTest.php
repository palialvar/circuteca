<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_and_login_normalize_email_but_preserve_password_spaces(): void
    {
        $password = ' Clave1234 ';

        $this->postJson('/api/register', [
            'name' => '  Ana  ',
            'terms_accepted' => true,
            'email' => '  ANA@EXAMPLE.COM  ',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertCreated()
            ->assertJsonPath('user.name', 'Ana')
            ->assertJsonPath('user.email', 'ana@example.com');

        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertFalse(Hash::check('Clave1234', $user->password));

        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login', [
            'email' => '  ANA@EXAMPLE.COM  ',
            'password' => $password,
        ])->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_profile_trims_fields_and_turns_blank_location_into_null(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'location' => 'CABA']);

        $this->actingAs($user)->postJson('/api/profile', [
            'name' => '  Ana Perez  ',
            'email' => '  ANA@EXAMPLE.COM  ',
            'location' => '   ',
        ])->assertOk()
            ->assertJsonPath('user.name', 'Ana Perez')
            ->assertJsonPath('user.email', 'ana@example.com')
            ->assertJsonPath('user.location', null);

        $this->assertNull($user->fresh()->location);
    }

    public function test_whitespace_only_searches_are_rejected_before_querying_the_provider(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());

        foreach (['/api/books/search', '/api/users/search'] as $endpoint) {
            $this->getJson($endpoint.'?q=%20%20%20')
                ->assertUnprocessable()->assertJsonValidationErrors('q');
        }

        Http::assertNothingSent();
    }
}
