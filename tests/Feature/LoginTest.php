<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['login.users' => 'meila:'.Hash::make('rahasia123').';dosen:'.Hash::make('rahasia456')]);
    }

    public function test_pages_redirect_to_login_when_not_logged_in(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/raw-data')->assertRedirect('/login');
        $this->get('/login')->assertOk();
    }

    public function test_api_and_export_are_locked(): void
    {
        foreach (['points', 'measurements', 'measurements/1', 'exports?range=all&format=csv'] as $path) {
            $this->get('/api/v1/monitoring/'.$path)->assertStatus(401);
        }
    }

    public function test_overview_stays_open_for_the_mobile_app(): void
    {
        $this->getJson('/api/v1/monitoring/overview')->assertOk();
    }

    public function test_every_account_can_log_in_and_log_out(): void
    {
        foreach (['meila' => 'rahasia123', 'dosen' => 'rahasia456'] as $name => $password) {
            $this->post('/login', ['username' => $name, 'password' => $password])->assertRedirect('/');
            $this->get('/')->assertOk();
            $this->getJson('/api/v1/monitoring/overview')->assertOk();
            $this->post('/logout')->assertRedirect('/login');
            $this->get('/')->assertRedirect('/login');
        }
    }

    public function test_wrong_password_is_rejected_and_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'meila', 'password' => 'salah'])->assertSessionHasErrors('username');
        }

        // Setelah 5 kali gagal, password yang benar pun ditahan sementara.
        $this->post('/login', ['username' => 'meila', 'password' => 'rahasia123'])->assertSessionHasErrors('username');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_removing_an_account_ends_its_session(): void
    {
        $this->post('/login', ['username' => 'meila', 'password' => 'rahasia123']);
        config(['login.users' => '']);

        $this->get('/')->assertRedirect('/login');
    }
}
