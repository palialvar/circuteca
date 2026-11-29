<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValidationMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_registration_uses_accents_and_a_spanish_error_summary(): void
    {
        $this->postJson('/api/register', [])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'La contraseña es obligatoria.')
            ->assertJsonPath('message', 'El nombre es obligatorio. (y 2 errores más)');
    }

    public function test_custom_book_messages_use_accents_and_argentine_spanish(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/library/manual', [
            'title' => '', 'reading_status' => 'invalid', 'published_date' => '2024-02-30',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.title.0', 'El título es obligatorio.')
            ->assertJsonPath('errors.reading_status.0', 'Seleccioná Por leer, Leyendo o Leído.')
            ->assertJsonPath('errors.published_date.0', 'La fecha de publicación no es válida.');

        $this->getJson('/api/books/search?q=a')->assertUnprocessable()
            ->assertJsonPath('errors.q.0', 'Ingresá al menos 2 caracteres.');
    }

    public function test_default_laravel_messages_translate_fields_and_preserve_validation_keys(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/profile/activities?page=texto')->assertUnprocessable()
            ->assertJsonPath('errors.page.0', 'El campo página debe ser un número entero.');
    }

    public function test_login_and_password_recovery_messages_use_accents(): void
    {
        $this->postJson('/api/login', ['email' => 'incorrecto', 'password' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Ingresá un email válido.')
            ->assertJsonPath('errors.password.0', 'La contraseña es obligatoria.');

        $this->postJson('/api/reset-password', [])->assertUnprocessable()
            ->assertJsonPath('errors.token.0', 'El enlace no es válido.')
            ->assertJsonPath('errors.password.0', 'Ingresá una nueva contraseña.');
    }
}
