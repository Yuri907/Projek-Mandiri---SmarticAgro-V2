<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LogsIn;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use LogsIn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logIn();
    }

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
