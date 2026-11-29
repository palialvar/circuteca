<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\Book;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($this->admin);
    }

    private function input(array $changes = []): array
    {
        return array_replace([
            'name' => 'Nueva Persona', 'email' => 'nueva@example.com', 'location' => 'CABA',
            'password' => 'password123', 'password_confirmation' => 'password123', 'is_admin' => false,
        ], $changes);
    }

    private function item(User $owner): LibraryItem
    {
        $book = Book::create([
            'identity_key' => 'admin:test', 'title' => 'Libro conservado',
            'authors' => ['Autora'], 'genres' => [],
        ]);

        return LibraryItem::create([
            'user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'read', 'availability_status' => 'available_for_gift',
        ]);
    }

    public function test_admin_can_create_and_edit_users_without_leaking_credentials(): void
    {
        $response = $this->postJson('/api/admin/users', $this->input([
            'name' => ' Nueva   Persona ', 'email' => ' NUEVA@EXAMPLE.COM ',
        ]))->assertCreated()->assertJsonPath('user.name', 'Nueva Persona')
            ->assertJsonPath('user.email', 'nueva@example.com')->assertJsonPath('user.is_active', true)
            ->assertJsonMissingPath('user.password')->assertJsonMissingPath('user.remember_token');
        $id = $response->json('user.id');
        $user = User::findOrFail($id);
        $this->assertTrue(Hash::check('password123', $user->password));
        $password = $user->password;
        $this->patchJson('/api/admin/users/'.$id, $this->input([
            'name' => 'Nuevo nombre', 'is_admin' => true, 'password' => 'ignorada123',
        ]))->assertOk()->assertJsonPath('user.is_admin', true);
        $this->assertSame($password, $user->fresh()->password);
        $this->getJson('/api/admin/users/'.$id)->assertOk()->assertJsonMissingPath('user.password');
        $this->assertDatabaseCount('activities', 2);
    }

    public function test_validation_rejects_duplicate_emails_and_invalid_creation_without_side_effects(): void
    {
        $this->postJson('/api/admin/users', $this->input(['email' => $this->admin->email]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/admin/users', $this->input(['password_confirmation' => 'wrong']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/admin/users', $this->input(['is_admin' => 'yes']))
            ->assertUnprocessable()->assertJsonValidationErrors('is_admin');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_deactivation_preserves_books_and_activity_removes_sessions_and_hides_public_gifts(): void
    {
        $owner = User::factory()->create();
        $item = $this->item($owner);
        Activity::create(['user_id' => $owner->id, 'type' => 'test', 'description' => 'Conservar', 'metadata' => []]);
        DB::table('sessions')->insert([
            'id' => 'target-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'admin-session', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time(),
        ]);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk();
        $this->patchJson('/api/admin/users/'.$owner->id.'/status', ['is_active' => false])
            ->assertOk()->assertJsonPath('user.is_active', false);
        $this->assertDatabaseHas('library_items', ['id' => $item->id]);
        $this->assertDatabaseHas('books', ['id' => $item->book_id]);
        $this->assertDatabaseHas('activities', ['user_id' => $owner->id, 'type' => 'test']);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'admin-session']);
        $this->getJson('/api/public/gifts/'.$item->id)->assertNotFound();
        $this->getJson('/api/public/gifts')->assertJsonCount(0, 'items');
        $this->postJson('/api/library/'.$item->id.'/requests', ['type' => 'gift'])->assertConflict();
        $this->postJson('/api/friendships', ['user_id' => $owner->id])->assertUnprocessable();
        $this->patchJson('/api/admin/users/'.$owner->id.'/status', ['is_active' => true])
            ->assertOk()->assertJsonPath('user.is_active', true);
        $this->getJson('/api/public/gifts/'.$item->id)->assertOk();
        $this->assertDatabaseCount('library_items', 1);
    }

    public function test_admin_cannot_disable_or_demote_self_and_no_hard_delete_route_exists(): void
    {
        $this->patchJson('/api/admin/users/'.$this->admin->id.'/status', ['is_active' => false])->assertConflict();
        $this->patchJson('/api/admin/users/'.$this->admin->id, $this->input([
            'email' => $this->admin->email, 'is_admin' => false,
        ]))->assertConflict();
        $this->deleteJson('/api/admin/users/'.$this->admin->id)->assertStatus(405);
        $this->assertTrue($this->admin->fresh()->is_admin);
        $this->assertTrue($this->admin->fresh()->is_active);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_users_are_paginated_searchable_and_filterable_without_sensitive_fields(): void
    {
        User::factory()->count(22)->create();
        $target = User::factory()->create(['name' => 'Persona %_literal']);
        $target->forceFill(['is_active' => false])->save();
        $this->getJson('/api/admin/users')->assertOk()->assertJsonCount(20, 'items')
            ->assertJsonPath('total', 24)->assertJsonPath('last_page', 2)->assertJsonMissingPath('items.0.password');
        $this->getJson('/api/admin/users?page=2')->assertJsonCount(4, 'items');
        $this->getJson('/api/admin/users?status=inactive')->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $target->id);
        $this->getJson('/api/admin/users?q='.urlencode('%_'))->assertJsonCount(1, 'items');
        $this->getJson('/api/admin/users?status=bad&page=0')->assertUnprocessable();
    }

    public function test_role_removal_blocks_admin_access_on_the_next_request(): void
    {
        $other = User::factory()->create();
        $other->forceFill(['is_admin' => true])->save();
        $this->patchJson('/api/admin/users/'.$other->id, $this->input([
            'email' => $other->email, 'is_admin' => false,
        ]))->assertOk();
        $this->actingAs($other->fresh())->getJson('/api/admin/dashboard')->assertForbidden();
    }

    public function test_storage_error_rolls_back_status_sessions_and_audit_activity(): void
    {
        $target = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'preserved-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time(),
        ]);
        $event = 'eloquent.creating: '.Activity::class;
        Event::listen($event, function (): void {
            throw new RuntimeException('Fallo simulado.');
        });
        try {
            $this->patchJson('/api/admin/users/'.$target->id.'/status', ['is_active' => false])->assertStatus(500);
        } finally {
            Event::forget($event);
        }
        $this->assertTrue($target->fresh()->is_active);
        $this->assertDatabaseHas('sessions', ['id' => 'preserved-session']);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_dashboard_counts_real_data_and_empty_metrics(): void
    {
        $user = User::factory()->create();
        $this->item($user);
        User::factory()->create()->forceFill(['is_active' => false])->save();
        $this->getJson('/api/admin/dashboard')->assertOk()
            ->assertJsonPath('statistics.users', 3)->assertJsonPath('statistics.active_users', 2)
            ->assertJsonPath('statistics.inactive_users', 1)->assertJsonPath('statistics.administrators', 1)
            ->assertJsonPath('statistics.library_items', 1)->assertJsonPath('statistics.public_gifts', 1)
            ->assertJsonPath('statistics.active_loans', 0)->assertJsonPath('statistics.delivered_gifts', 0);
    }
}
