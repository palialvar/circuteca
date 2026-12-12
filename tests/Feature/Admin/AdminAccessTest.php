<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_regular_users_cannot_access_admin_endpoints(): void
    {
        $target = User::factory()->create();
        foreach (['/api/admin/dashboard', '/api/admin/users', '/api/admin/users/'.$target->id] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        $this->actingAs($target);
        $this->getJson('/api/admin/dashboard')->assertForbidden();
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/users/'.$target->id)->assertForbidden();
        $this->postJson('/api/admin/users', [])->assertForbidden();
        $this->patchJson('/api/admin/users/'.$target->id, [])->assertForbidden();
        $this->patchJson('/api/admin/users/'.$target->id.'/status', ['is_active' => false])->assertForbidden();
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_registration_cannot_assign_administrator_privileges(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Usuario', 'email' => 'normal@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'is_admin' => true, 'is_active' => false,
            'terms_accepted' => true,
        ])->assertCreated()->assertJsonPath('user.is_admin', false);
        $user = User::where('email', 'normal@example.com')->firstOrFail();
        $this->assertFalse($user->is_admin);
        $this->assertTrue($user->is_active);
    }

    public function test_session_and_login_report_role_without_returning_credentials(): void
    {
        $admin = User::factory()->create(['password' => 'password123']);
        $admin->forceFill(['is_admin' => true])->save();
        $this->postJson('/api/login', ['email' => $admin->email, 'password' => 'password123'])
            ->assertOk()->assertJsonPath('user.is_admin', true)->assertJsonMissingPath('user.password');
        $this->getJson('/api/me')->assertJsonPath('user.is_admin', true);
    }

    public function test_inactive_accounts_cannot_login_or_use_an_existing_session(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $user->forceFill(['is_active' => false, 'is_admin' => true])->save();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertUnprocessable();
        $this->assertGuest();
        $this->actingAs($user)->getJson('/api/admin/dashboard')->assertUnauthorized();
        $this->assertGuest();
        $this->actingAs($user)->postJson('/api/library/manual', [
            'title' => 'No permitido', 'reading_status' => 'read',
        ])->assertUnauthorized();
        $this->assertDatabaseCount('library_items', 0);
    }

    public function test_bootstrap_command_requires_an_existing_active_account(): void
    {
        $this->artisan('admin:grant', ['email' => 'missing@example.com'])->assertFailed();
        $user = User::factory()->create();
        $this->artisan('admin:grant', ['email' => $user->email])->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);
        $user->refresh()->forceFill(['is_active' => false, 'is_admin' => false])->save();
        $this->artisan('admin:grant', ['email' => $user->email])->assertFailed();
        $this->assertFalse($user->fresh()->is_admin);
    }
}
