<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationClosedTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_view_route_is_not_registered(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_register_store_route_is_not_registered(): void
    {
        $this->post('/register', [
            'name' => 'Tenant Owner',
            'email' => 'owner@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_starter_dashboard_route_does_not_exist(): void
    {
        $this->get('/dashboard')->assertNotFound();
    }

    public function test_default_auth_routes_are_not_registered_in_phase_01(): void
    {
        $this->get('/login')->assertNotFound();
        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'password'])->assertNotFound();
        $this->post('/logout')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
        $this->get('/reset-password/token')->assertNotFound();
        $this->get('/user/confirm-password')->assertNotFound();
    }

    public function test_starter_settings_routes_do_not_exist(): void
    {
        $this->get('/settings/profile')->assertNotFound();
        $this->get('/settings/security')->assertNotFound();
        $this->get('/settings/appearance')->assertNotFound();
    }
}
