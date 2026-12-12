<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SubscriberTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_enable_and_remove_subscription_without_admin_access(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $input = [
            'name' => 'Suscriptor', 'email' => 'suscriptor@example.com',
            'password' => 'Password123', 'password_confirmation' => 'Password123',
            'is_admin' => false, 'is_subscriber' => true,
        ];
        $id = $this->actingAs($admin)->postJson('/api/admin/users', $input)
            ->assertCreated()->assertJsonPath('user.is_subscriber', true)
            ->assertJsonPath('user.is_admin', false)->json('user.id');
        $subscriber = User::findOrFail($id);
        $this->actingAs($subscriber)->getJson('/api/me')->assertOk()->assertJsonPath('user.is_subscriber', true);
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/admin/users/'.$id)
            ->assertOk()->assertJsonPath('user.is_subscriber', true);
        $this->patchJson('/api/admin/users/'.$id, [...$input, 'is_subscriber' => false])
            ->assertOk()->assertJsonPath('user.is_subscriber', false);
        $this->assertFalse($subscriber->fresh()->is_subscriber);
        $this->patchJson('/api/admin/users/'.$id, $input)->assertOk();
        $this->assertTrue($subscriber->fresh()->is_subscriber);
        $this->assertDatabaseHas('activities', ['type' => 'admin.user_updated']);
        $this->patchJson('/api/admin/users/'.$id, [...$input, 'is_subscriber' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('is_subscriber');
        $this->assertTrue($subscriber->fresh()->is_subscriber);
    }

    public function test_subscription_cannot_be_self_assigned_at_registration_or_in_profile(): void
    {
        Notification::fake();
        $this->postJson('/api/register', [
            'name' => 'Usuario común', 'email' => 'usuario@example.com',
            'password' => 'Password123', 'password_confirmation' => 'Password123',
            'is_subscriber' => true,
            'terms_accepted' => true,
        ])->assertCreated()->assertJsonPath('user.is_subscriber', false);
        $user = User::where('email', 'usuario@example.com')->firstOrFail();
        Notification::assertSentTo($user, WelcomeNotification::class);
        $this->actingAs($user)->postJson('/api/profile', [
            'name' => $user->name, 'email' => $user->email, 'is_subscriber' => true,
        ])->assertOk();
        $this->assertFalse($user->fresh()->is_subscriber);
        $this->patchJson('/api/admin/users/'.$user->id, ['is_subscriber' => true])->assertForbidden();
    }
}
