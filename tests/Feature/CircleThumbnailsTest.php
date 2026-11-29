<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookRequest;
use App\Models\Friendship;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CircleThumbnailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_accepted_members_receive_a_protected_photo_url(): void
    {
        Storage::fake('local');
        $viewer = User::factory()->create();
        $member = User::factory()->create([
            'name' => 'Persona con foto',
            'photo_path' => UploadedFile::fake()->image('perfil.jpg')->store('profile-photos', 'local'),
        ]);
        $friendship = Friendship::create([
            'user_low_id' => min($viewer->id, $member->id),
            'user_high_id' => max($viewer->id, $member->id),
            'requested_by_id' => $viewer->id,
            'status' => 'pending',
        ]);

        $this->actingAs($viewer);
        foreach (['pending', 'rejected'] as $status) {
            $friendship->update(['status' => $status]);
            $this->getJson('/api/users/search?user_id='.$member->id)
                ->assertOk()->assertJsonPath('items.0.photo_url', null);
            $this->getJson('/api/circle/'.$member->id.'/photo')->assertForbidden();
        }

        $friendship->update(['status' => 'accepted']);
        $response = $this->getJson('/api/circle')->assertOk();
        $url = $response->json('items.0.photo_url');
        $this->assertStringStartsWith('/api/circle/'.$member->id.'/photo?v=', $url);
        $this->assertStringNotContainsString('profile-photos/', $response->getContent());
        $this->assertStringNotContainsString($member->email, $response->getContent());
        $this->getJson($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->getJson('https://backend.example.com/api/circle/'.$member->id.'/profile')
            ->assertOk()->assertJsonPath('person.photo_url', $url);
        $this->getJson('/api/users/search?user_id='.$member->id)
            ->assertOk()->assertJsonPath('items.0.photo_url', $url);

        $member->update(['photo_path' => null]);
        $this->getJson('/api/circle')->assertOk()->assertJsonPath('items.0.photo_url', null);

        $friendship->update(['status' => 'rejected']);
        $this->getJson($url)->assertForbidden();
    }

    public function test_both_request_participants_see_the_cover_but_unrelated_users_do_not(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $stranger = User::factory()->create();
        $book = Book::create([
            'identity_key' => 'test:circle-thumbnail',
            'title' => 'Libro con portada',
            'authors' => ['Autora'],
            'thumbnail' => 'https://example.com/portada.jpg',
        ]);
        $item = LibraryItem::create([
            'user_id' => $owner->id, 'book_id' => $book->id,
            'reading_status' => 'read', 'availability_status' => 'available_for_gift',
        ]);
        BookRequest::create([
            'library_item_id' => $item->id,
            'requester_id' => $reader->id, 'owner_id' => $owner->id,
            'type' => 'gift', 'status' => 'pending',
        ]);

        foreach ([[$owner, 'incoming'], [$reader, 'outgoing']] as [$viewer, $direction]) {
            $response = $this->actingAs($viewer)->getJson('/api/book-requests?direction='.$direction)
                ->assertOk()->assertJsonPath('items.0.thumbnail', $book->thumbnail)
                ->assertJsonPath('items.0.title', $book->title);
            $this->assertStringNotContainsString($owner->email, $response->getContent());
            $this->assertStringNotContainsString($reader->email, $response->getContent());
        }

        $book->update(['thumbnail' => null]);
        $this->actingAs($owner)->getJson('/api/book-requests')
            ->assertOk()->assertJsonPath('items.0.thumbnail', null);
        $this->actingAs($stranger)->getJson('/api/book-requests')
            ->assertOk()->assertJsonCount(0, 'items');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/book-requests')->assertUnauthorized();
    }
}
