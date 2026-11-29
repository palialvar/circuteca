<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_only_their_own_profile(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['name' => 'Otra persona']);

        $this->actingAs($me)->postJson('/api/profile', [
            'name' => ' Ana Perez ',
            'email' => $me->email,
            'location' => ' Buenos Aires ',
            'user_id' => $other->id,
            'photo_path' => 'archivo-no-permitido.jpg',
        ])->assertOk()
            ->assertJsonPath('user.id', $me->id)
            ->assertJsonPath('user.name', 'Ana Perez')
            ->assertJsonPath('user.location', 'Buenos Aires');

        $this->assertSame('Ana Perez', $me->fresh()->name);
        $this->assertSame('Buenos Aires', $me->fresh()->location);
        $this->assertNull($me->fresh()->photo_path);
        $this->assertSame('Otra persona', $other->fresh()->name);
        $this->assertSame(1, $me->activities()->count());
        $this->assertSame(0, $other->activities()->count());
    }

    public function test_email_change_requires_the_current_password(): void
    {
        $me = User::factory()->create(['password' => 'ClaveSegura123']);
        $oldEmail = $me->email;
        $input = ['name' => $me->name, 'email' => 'nuevo@example.com'];

        $this->actingAs($me)->postJson('/api/profile', $input)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $input['current_password'] = 'Incorrecta123';

        $this->postJson('/api/profile', $input)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertSame($oldEmail, $me->fresh()->email);
        $this->assertSame(0, $me->activities()->count());

        $input['current_password'] = 'ClaveSegura123';

        $this->postJson('/api/profile', $input)->assertOk();
        $this->assertSame('nuevo@example.com', $me->fresh()->email);
        $this->assertNull($me->fresh()->email_verified_at);
        $this->assertSame(1, $me->activities()->count());
    }
}