<?php

namespace Tests\Feature;

use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Comprueba acceso exclusivo, autoría, privacidad y almacenamiento del feed. */
class CommunityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.community_images_disk' => 'local', 'filesystems.profile_photos_disk' => 'local']);
        Storage::fake('local');
    }

    private function subscriber(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_subscriber' => true])->save();
        return $user;
    }

    private function makePost(User $user, string $body = 'Una lectura compartida'): CommunityPost
    {
        $post = new CommunityPost(['body' => $body]);
        $post->forceFill(['user_id' => $user->id])->save();
        return $post;
    }

    public function test_all_endpoints_require_authentication_and_subscription(): void
    {
        $owner = $this->subscriber();
        $post = $this->makePost($owner);
        $comment = $post->comments()->create(['body' => 'Hola', 'user_id' => $owner->id]);
        $endpoints = [
            ['GET', '/api/community/posts'], ['POST', '/api/community/posts'],
            ['DELETE', '/api/community/posts/'.$post->id], ['GET', '/api/community/posts/'.$post->id.'/image'],
            ['GET', '/api/community/posts/'.$post->id.'/comments'], ['POST', '/api/community/posts/'.$post->id.'/comments'],
            ['DELETE', '/api/community/comments/'.$comment->id], ['GET', '/api/community/users/'.$owner->id.'/photo'],
        ];
        foreach ($endpoints as [$method, $url]) $this->json($method, $url)->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        foreach ($endpoints as [$method, $url]) $this->json($method, $url)->assertForbidden();
        $this->assertDatabaseCount('community_posts', 1);
        $this->assertDatabaseCount('community_comments', 1);
    }

    public function test_revocation_and_inactive_accounts_lose_access_and_admins_can_enter(): void
    {
        $subscriber = $this->subscriber();
        $this->actingAs($subscriber)->getJson('/api/community/posts')->assertOk();
        $subscriber->forceFill(['is_subscriber' => false])->save();
        $this->getJson('/api/community/posts')->assertForbidden();
        $subscriber->forceFill(['is_subscriber' => true, 'is_active' => false])->save();
        $this->getJson('/api/community/posts')->assertUnauthorized();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->getJson('/api/community/posts')->assertOk();
    }

    public function test_feed_is_paginated_recent_first_and_excludes_private_data_and_inactive_authors(): void
    {
        $user = $this->subscriber();
        for ($i = 1; $i <= 12; $i++) $this->makePost($user, 'Lectura '.$i);
        $inactive = $this->subscriber();
        $inactive->forceFill(['is_active' => false])->save();
        $this->makePost($inactive);
        $response = $this->actingAs($user)->getJson('/api/community/posts')->assertOk()
            ->assertJsonCount(10, 'items')->assertJsonPath('total', 12)->assertJsonPath('last_page', 2)
            ->assertJsonPath('items.0.body', 'Lectura 12')->assertHeader('Cache-Control', 'no-store, private');
        $response->assertJsonMissingPath('items.0.author.email')->assertJsonMissingPath('items.0.image_path');
        $this->getJson('/api/community/posts?page=2')->assertJsonCount(2, 'items');
        $this->getJson('/api/community/posts?page=0')->assertUnprocessable();
    }

    public function test_publication_validates_content_and_ignores_forged_author(): void
    {
        $user = $this->subscriber();
        $other = $this->subscriber();
        $this->actingAs($user)->postJson('/api/community/posts', ['body' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson('/api/community/posts', ['body' => str_repeat('a', 5001)])->assertUnprocessable();
        $this->postJson('/api/community/posts', ['body' => 'Una publicación', 'user_id' => $other->id])
            ->assertCreated()->assertJsonPath('post.author.id', $user->id)->assertJsonPath('post.can_delete', true);
        $this->assertDatabaseCount('community_posts', 1);
    }

    public function test_image_is_optimized_private_and_unavailable_after_permission_loss_or_removal(): void
    {
        $user = $this->subscriber();
        $id = $this->actingAs($user)->post('/api/community/posts', [
            'image' => UploadedFile::fake()->image('foto.jpg', 2000, 1000),
        ], ['Accept' => 'application/json'])->assertCreated()->json('post.id');
        $post = CommunityPost::findOrFail($id);
        $contents = Storage::disk('local')->get($post->image_path);
        $this->assertStringStartsWith('community-images/', $post->image_path);
        $this->assertLessThanOrEqual(500 * 1024, strlen($contents));
        $size = getimagesizefromstring($contents);
        $this->assertSame(1600, $size[0]);
        $this->assertSame('image/webp', $size['mime']);
        $this->getJson('/api/community/posts/'.$id.'/image')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->actingAs(User::factory()->create())->getJson('/api/community/posts/'.$id.'/image')->assertForbidden();
        $user->forceFill(['is_subscriber' => false])->save();
        $this->actingAs($user)->getJson('/api/community/posts/'.$id.'/image')->assertForbidden();
        $user->forceFill(['is_subscriber' => true])->save();
        $this->deleteJson('/api/community/posts/'.$id)->assertNoContent();
        $this->assertFalse(Storage::disk('local')->exists($post->image_path));
        $this->getJson('/api/community/posts/'.$id.'/image')->assertNotFound();
    }

    public function test_invalid_image_and_storage_failure_do_not_save_publications(): void
    {
        $this->actingAs($this->subscriber())->post('/api/community/posts', [
            'image' => UploadedFile::fake()->create('documento.svg', 10, 'image/svg+xml'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        Storage::shouldReceive('disk')->with('local')->andReturnSelf();
        Storage::shouldReceive('put')->once()->andReturn(false);
        $this->post('/api/community/posts', ['image' => UploadedFile::fake()->image('foto.png')], ['Accept' => 'application/json'])->assertServerError();
        $this->assertDatabaseCount('community_posts', 0);
    }

    public function test_database_failure_cleans_uploaded_image(): void
    {
        CommunityPost::creating(function () { throw new RuntimeException('Fallo simulado'); });
        $this->actingAs($this->subscriber())->post('/api/community/posts', [
            'image' => UploadedFile::fake()->image('foto.jpg'),
        ], ['Accept' => 'application/json'])->assertServerError();
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('community_posts', 0);
    }

    public function test_only_author_and_admin_can_remove_content_and_comments_are_cascaded(): void
    {
        $owner = $this->subscriber(); $other = $this->subscriber();
        $post = $this->makePost($owner);
        $comment = $post->comments()->create(['body' => 'Comentario', 'user_id' => $other->id]);
        $this->actingAs($other)->deleteJson('/api/community/posts/'.$post->id)->assertForbidden();
        $this->actingAs($owner)->deleteJson('/api/community/comments/'.$comment->id)->assertForbidden();
        $this->actingAs($other)->deleteJson('/api/community/comments/'.$comment->id)->assertNoContent();
        $post->comments()->create(['body' => 'Otro', 'user_id' => $other->id]);
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->deleteJson('/api/community/posts/'.$post->id)->assertNoContent();
        $this->assertDatabaseCount('community_comments', 0);
    }

    public function test_comments_validate_paginate_and_do_not_expose_emails(): void
    {
        $owner = $this->subscriber(); $other = $this->subscriber(); $post = $this->makePost($owner);
        $this->actingAs($other)->postJson('/api/community/posts/'.$post->id.'/comments', ['body' => ' '])->assertUnprocessable();
        $this->postJson('/api/community/posts/'.$post->id.'/comments', ['body' => str_repeat('a', 2001)])->assertUnprocessable();
        $this->postJson('/api/community/posts/'.$post->id.'/comments', ['body' => 'Hola', 'user_id' => $owner->id])
            ->assertCreated()->assertJsonPath('comment.author.id', $other->id)->assertJsonMissingPath('comment.author.email');
        for ($i = 0; $i < 11; $i++) $post->comments()->create(['body' => 'Comentario '.$i, 'user_id' => $owner->id]);
        $this->getJson('/api/community/posts/'.$post->id.'/comments')->assertJsonCount(10, 'items')->assertJsonPath('total', 12);
        $this->getJson('/api/community/posts/'.$post->id.'/comments?page=2')->assertJsonCount(2, 'items');
        $owner->forceFill(['is_active' => false])->save();
        $this->getJson('/api/community/posts/'.$post->id.'/comments')->assertNotFound();
        $this->postJson('/api/community/posts/'.$post->id.'/comments', ['body' => 'No'])->assertNotFound();
    }

    public function test_author_photos_are_available_only_inside_the_community(): void
    {
        $owner = $this->subscriber(); $this->makePost($owner);
        $path = UploadedFile::fake()->image('perfil.jpg')->store('profile-photos', 'local');
        $owner->forceFill(['photo_path' => $path])->save();
        $this->actingAs($this->subscriber())->getJson('/api/community/users/'.$owner->id.'/photo')->assertOk();
        $this->actingAs(User::factory()->create())->getJson('/api/community/users/'.$owner->id.'/photo')->assertForbidden();
    }
}
