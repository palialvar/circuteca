<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Circulation;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeactivatedCircleAccountTest extends TestCase
{
    use RefreshDatabase;

    private function connect(User $first, User $second): Friendship
    {
        return Friendship::create([
            'user_low_id' => min($first->id, $second->id),
            'user_high_id' => max($first->id, $second->id),
            'requested_by_id' => $first->id,
            'status' => 'accepted',
        ]);
    }

    public function test_deactivation_hides_member_and_blocks_circle_resources_until_reactivation(): void
    {
        $disk = Storage::fake('local');
        $administrator = User::factory()->create();
        $administrator->forceFill(['is_admin' => true])->save();
        $viewer = User::factory()->create();
        $member = User::factory()->create([
            'photo_path' => UploadedFile::fake()->image('perfil.jpg')->store('profile-photos', 'local'),
        ]);
        $friendship = $this->connect($viewer, $member);
        $book = Book::create([
            'identity_key' => 'test:inactive-circle',
            'title' => 'Libro conservado',
            'authors' => ['Autora'],
        ]);
        $item = LibraryItem::create([
            'user_id' => $member->id,
            'book_id' => $book->id,
            'reading_status' => 'read',
            'availability_status' => 'available_for_loan',
        ]);
        $wish = WishlistItem::create(['user_id' => $member->id, 'book_id' => $book->id]);
        $movement = Circulation::create([
            'user_id' => $member->id,
            'library_item_id' => $item->id,
            'book_id' => $book->id,
            'recipient_user_id' => $viewer->id,
            'recipient_name' => $viewer->name,
            'book_title' => $book->title,
            'type' => 'loan',
            'status' => 'returned',
            'previous_availability' => 'available_for_loan',
            'started_on' => '2026-01-01',
            'completed_on' => '2026-01-02',
        ]);
        $paths = array_map(
            fn (string $resource) => "/api/circle/{$member->id}/{$resource}",
            ['profile', 'photo', 'wishlist', 'books']
        );

        $this->actingAs($viewer)->getJson('/api/circle')
            ->assertOk()->assertJsonPath('items.0.id', $member->id);
        foreach ($paths as $path) {
            $this->getJson($path)->assertOk();
        }

        $this->actingAs($administrator)
            ->patchJson("/api/admin/users/{$member->id}/status", ['is_active' => false])
            ->assertOk();

        $this->actingAs($viewer)->getJson('/api/circle')
            ->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('total', 0);
        foreach ($paths as $path) {
            $this->getJson($path)->assertForbidden()->assertDontSee($member->email);
        }
        $this->getJson('/api/users/search?user_id='.$member->id)
            ->assertOk()->assertJsonCount(0, 'items');

        $this->assertDatabaseHas('friendships', ['id' => $friendship->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('library_items', ['id' => $item->id, 'availability_status' => 'available_for_loan']);
        $this->assertDatabaseHas('wishlist_items', ['id' => $wish->id]);
        $this->assertDatabaseHas('circulations', ['id' => $movement->id, 'status' => 'returned']);
        $this->assertTrue($disk->exists($member->photo_path));

        $this->actingAs($administrator)
            ->patchJson("/api/admin/users/{$member->id}/status", ['is_active' => true])
            ->assertOk();

        $this->actingAs($viewer)->getJson('/api/circle')
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $member->id);
        foreach ($paths as $path) {
            $this->getJson($path)->assertOk();
        }
        $this->getJson("/api/circle/{$member->id}/wishlist")->assertJsonPath('items.0.id', $wish->id);
        $this->getJson("/api/circle/{$member->id}/books")->assertJsonPath('items.0.id', $item->id);
        $this->assertDatabaseCount('friendships', 1);
        $this->assertDatabaseCount('circulations', 1);
    }

    public function test_inactive_members_are_filtered_before_pagination_on_both_sides_of_the_friendship(): void
    {
        $earlierInactive = User::factory()->count(11)->create();
        foreach ($earlierInactive as $member) {
            $member->forceFill(['is_active' => false])->save();
        }
        $earlierActive = User::factory()->create();
        $viewer = User::factory()->create();
        $laterActive = User::factory()->create();
        $laterInactive = User::factory()->count(11)->create();
        foreach ($laterInactive as $member) {
            $member->forceFill(['is_active' => false])->save();
        }

        foreach ($earlierInactive->concat([$earlierActive, $laterActive])->concat($laterInactive) as $member) {
            $this->connect($viewer, $member);
        }

        $response = $this->actingAs($viewer)->getJson('/api/circle?page=1')
            ->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('total', 2)->assertJsonPath('last_page', 1);
        $this->assertEqualsCanonicalizing(
            [$earlierActive->id, $laterActive->id],
            array_column($response->json('items'), 'id')
        );
        $this->assertDatabaseCount('friendships', 24);
    }
}
