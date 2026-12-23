<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PersistentSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_remembers_the_account_after_the_session_is_lost(): void
    {
        $user = User::factory()->create();
        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $name = Auth::guard()->getRecallerName();
        $cookie = $response->getCookie($name);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(time() + 30 * 86400, $cookie->getExpiresTime(), 5);
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->withCredentials()->withCookie($name, $cookie->getValue())->getJson('/api/me')->assertOk()
            ->assertJsonPath('user.id', $user->id)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertTrue(Auth::guard()->viaRemember());
        $this->postJson('/api/logout')->assertOk();
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->withCookie($name, $cookie->getValue())->getJson('/api/me')->assertOk()->assertJsonPath('user', null);
    }

    public function test_registration_also_remembers_access_and_deactivated_accounts_cannot_restore_it(): void
    {
        Notification::fake();
        $response = $this->postJson('/api/register', ['name' => 'Ana', 'email' => 'ana@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123', 'terms_accepted' => true])->assertCreated();
        $name = Auth::guard()->getRecallerName();
        $cookie = $response->getCookie($name);
        $this->assertNotNull($cookie);
        User::firstOrFail()->forceFill(['is_active' => false])->save();
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->withCredentials()->withCookie($name, $cookie->getValue())->getJson('/api/me')->assertUnauthorized();
    }
}
