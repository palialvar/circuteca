<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\User;
use App\Services\Admin\UserManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserManagementServiceTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    public function test_stale_administrator_objects_cannot_bypass_current_permissions(): void
    {
        $target = User::factory()->create();

        foreach (['is_admin', 'is_active'] as $permission) {
            $administrator = $this->administrator();
            User::query()->whereKey($administrator->id)->update([$permission => false]);

            try {
                app(UserManagementService::class)->save($administrator, $target, ['name' => 'No permitido']);
                $this->fail('Debe comprobar los permisos actuales dentro de la transacción.');
            } catch (AuthorizationException) {
                $this->assertSame($target->name, $target->fresh()->name);
                $this->assertDatabaseCount('activities', 0);
            }
        }
    }

    public function test_two_administrators_cannot_use_stale_permissions_to_remove_all_access(): void
    {
        $first = $this->administrator();
        $second = $this->administrator();
        $service = app(UserManagementService::class);

        $service->save($first, $second, ['is_admin' => false]);

        try {
            $service->save($second, $first, ['is_admin' => false]);
            $this->fail('El segundo administrador ya perdió sus permisos.');
        } catch (AuthorizationException) {
            $this->assertTrue($first->fresh()->isActiveAdministrator());
            $this->assertFalse($second->fresh()->is_admin);
            $this->assertDatabaseCount('activities', 1);
        }
    }

    public function test_a_deleted_target_is_not_recreated_by_a_stale_reference(): void
    {
        $administrator = $this->administrator();
        $target = User::factory()->create();
        User::query()->whereKey($target->id)->delete();

        try {
            app(UserManagementService::class)->save($administrator, $target, ['name' => 'No recrear']);
            $this->fail('La cuenta seleccionada ya no existe.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseMissing('users', ['id' => $target->id]);
            $this->assertDatabaseCount('activities', 0);
        }
    }

    public function test_repeating_an_unchanged_active_account_does_not_add_an_audit_event(): void
    {
        $administrator = $this->administrator();
        $target = User::factory()->create();
        $updatedAt = $target->getRawOriginal('updated_at');

        $result = app(UserManagementService::class)->save($administrator, $target, [
            'name' => $target->name,
            'email' => $target->email,
            'is_admin' => false,
            'is_active' => true,
        ]);

        $this->assertSame($updatedAt, $result->getRawOriginal('updated_at'));
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_email_changes_revoke_only_the_target_credentials_and_preserve_audit_snapshots(): void
    {
        $administrator = $this->administrator();
        $target = User::factory()->create(['email_verified_at' => now(), 'remember_token' => 'old-token']);
        $oldEmail = $target->email;

        foreach ([$administrator, $target] as $user) {
            DB::table('sessions')->insert([
                'id' => 'session-'.$user->id,
                'user_id' => $user->id,
                'payload' => '',
                'last_activity' => time(),
            ]);
            DB::table('password_reset_tokens')->insert([
                'email' => $user->email,
                'token' => 'stored-token',
                'created_at' => now(),
            ]);
        }

        $result = app(UserManagementService::class)->save($administrator, $target, ['email' => 'cambiado@example.com']);

        $this->assertNull($result->email_verified_at);
        $this->assertNotSame('old-token', $result->remember_token);
        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $oldEmail]);
        $this->assertDatabaseHas('sessions', ['user_id' => $administrator->id]);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $administrator->email]);

        $activity = Activity::sole();
        $this->assertSame('admin.user_updated', $activity->type);
        $this->assertSame($oldEmail, $activity->metadata['before']['email']);
        $this->assertSame('cambiado@example.com', $activity->metadata['after']['email']);
        $this->assertArrayNotHasKey('password', $activity->metadata['after']);
        $this->assertArrayNotHasKey('remember_token', $activity->metadata['after']);
    }
}
