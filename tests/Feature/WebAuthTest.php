<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_guest_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_valid_credentials_log_into_web_session(): void
    {
        $user = $this->createUser(1, 'admin');

        $this->post('/login', [
            'username' => 'admin',
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user, 'web');

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Dashboard');
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $this->createUser(1, 'admin');

        $this->from('/login')->post('/login', [
            'username' => 'admin',
            'password' => 'wrong-password',
        ])->assertRedirect('/login')
            ->assertSessionHasErrors('username');

        $this->assertGuest('web');
    }

    public function test_dashboard_requires_session_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_user_is_redirected_away_from_login(): void
    {
        $user = $this->createUser(1, 'admin');

        $this->actingAs($user, 'web')
            ->get('/login')
            ->assertRedirect('/dashboard');
    }

    public function test_logout_clears_session(): void
    {
        $user = $this->createUser(1, 'admin');

        $this->actingAs($user, 'web')
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest('web');
    }
}
