<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Comprueba que el backend responde sin necesitar archivos del frontend.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertJsonPath('application', 'Circuteca')
            ->assertJsonPath('message', 'El backend de Circuteca está en funcionamiento.');
    }
}
