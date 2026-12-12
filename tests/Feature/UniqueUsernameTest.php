<?php

namespace Tests\Feature;

use App\Models\User;
use App\Rules\UniqueUsername;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UniqueUsernameTest extends TestCase
{
    use RefreshDatabase;

    private function registration(string $name): array
    {
        return ['name' => $name, 'email' => 'nueva@example.com', 'terms_accepted' => true,
            'password' => 'Clave1234', 'password_confirmation' => 'Clave1234'];
    }

    public function test_registration_rejects_case_and_spacing_variants_even_for_inactive_accounts(): void
    {
        Notification::fake();
        User::factory()->create(['name' => 'Ána Lectora', 'is_active' => false]);

        foreach (['Ána Lectora', 'ána lectora', '  ÁNA   LECTORA  '] as $name) {
            $this->postJson('/api/register', $this->registration($name))->assertUnprocessable()
                ->assertJsonPath('errors.name.0', UniqueUsername::MESSAGE);
        }

        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
        $this->assertGuest();
    }

    public function test_profile_can_keep_its_name_but_cannot_claim_another_users_name(): void
    {
        $owner = User::factory()->create(['name' => 'Paloma']);
        User::factory()->create(['name' => 'Agustina']);
        $input = ['name' => 'PALOMA', 'email' => $owner->email];

        $this->actingAs($owner)->postJson('/api/profile', $input)->assertOk()
            ->assertJsonPath('user.name', 'PALOMA');
        $this->assertSame(User::usernameKey('Paloma'), $owner->fresh()->name_key);

        $this->postJson('/api/profile', [...$input, 'name' => 'agustina', 'location' => 'Otra ciudad'])
            ->assertUnprocessable()->assertJsonPath('errors.name.0', UniqueUsername::MESSAGE);
        $this->assertSame('PALOMA', $owner->fresh()->name);
        $this->assertNull($owner->fresh()->location);
        $this->assertArrayNotHasKey('name_key', $owner->fresh()->toArray());
    }

    public function test_admin_creation_and_editing_enforce_the_same_rule(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create(['name' => 'Paloma']);
        $other = User::factory()->create(['name' => 'Agustina']);

        $this->actingAs($admin)->postJson('/api/admin/users', [
            ...$this->registration('paloma'), 'is_admin' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson('/api/admin/users/'.$other->id, [
            'name' => 'PALOMA', 'email' => $other->email, 'is_admin' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson('/api/admin/users/'.$owner->id, [
            'name' => 'Paloma', 'email' => $owner->email, 'is_admin' => false,
        ])->assertOk();

        $this->assertDatabaseCount('users', 3);
        $this->assertSame('Agustina', $other->fresh()->name);
    }

    public function test_database_rejects_duplicate_names_when_form_validation_is_bypassed(): void
    {
        User::factory()->create(['name' => 'Paloma']);
        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['name' => 'paloma']);
    }

    public function test_a_registration_race_returns_a_name_error_instead_of_an_email_error(): void
    {
        Notification::fake();
        $event = 'eloquent.creating: '.User::class;
        Event::listen($event, function (User $user) {
            DB::table('users')->insert([
                'name' => $user->name, 'name_key' => $user->name_key,
                'email' => 'competidora@example.com', 'password' => $user->password,
            ]);
        });
        try {
            $this->postJson('/api/register', $this->registration('Paloma'))->assertUnprocessable()
                ->assertJsonPath('errors.name.0', UniqueUsername::MESSAGE)
                ->assertJsonMissingPath('errors.email');
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseMissing('users', ['email' => 'nueva@example.com']);
        Notification::assertNothingSent();
    }

    public function test_migration_preserves_existing_accounts_and_checks_duplicates_before_changing_schema(): void
    {
        $user = User::factory()->create(['name' => 'Paloma']);
        $migration = require database_path('migrations/2026_11_28_180000_make_usernames_unique.php');
        $migration->down();
        $migration->up();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Paloma',
            'name_key' => User::usernameKey('Paloma')]);

        $migration->down();
        DB::table('users')->insert(['name' => 'paloma', 'email' => 'otra@example.com', 'password' => 'hash']);
        try {
            $migration->up();
            $this->fail('La migración debe detenerse si hay nombres repetidos.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('nombres de usuario repetidos', $exception->getMessage());
        }
        $this->assertFalse(Schema::hasColumn('users', 'name_key'));
        $this->assertDatabaseCount('users', 2);
    }
}
