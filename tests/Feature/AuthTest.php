<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_jwt_for_valid_credentials(): void
    {
        $this->createUser(1, 'admin');

        $response = $this->postJson('/api/login', [
            'username' => 'admin',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'expires_in', 'user' => ['role']]);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->createUser(1, 'admin');

        $this->postJson('/api/login', [
            'username' => 'admin',
            'password' => 'wrong-password',
        ])->assertStatus(401);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertStatus(401);
    }

    public function test_me_returns_authenticated_user(): void
    {
        $user = $this->createUser(3, 'cashier');

        $this->withHeaders($this->bearer($user))
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.username', 'cashier');
    }

    public function test_refresh_and_logout_lifecycle(): void
    {
        $user = $this->createUser(1, 'admin');
        $token = $this->postJson('/api/login', [
            'username' => 'admin',
            'password' => 'secret123',
        ])->json('token');

        app('tymon.jwt')->unsetToken();
        $newToken = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/refresh')
            ->assertOk()
            ->json('token');

        $this->assertNotSame($token, $newToken);

        app('tymon.jwt')->unsetToken();
        $this->withHeader('Authorization', 'Bearer '.$newToken)
            ->postJson('/api/logout')
            ->assertOk();
    }

    public function test_admin_can_register_staff(): void
    {
        $admin = $this->createUser(1, 'admin');

        $this->withHeaders($this->bearer($admin))
            ->postJson('/api/register', [
                'full_name'             => 'New Cashier',
                'username'              => 'newcashier',
                'email'                 => 'newcashier@example.com',
                'phone'                 => '099999999',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'role_id'               => 3,
            ])
            ->assertCreated();
    }

    public function test_cashier_cannot_register_staff(): void
    {
        $cashier = $this->createUser(3, 'cashier');

        $this->withHeaders($this->bearer($cashier))
            ->postJson('/api/register', [
                'full_name'             => 'Nope',
                'username'              => 'nope',
                'email'                 => 'nope@example.com',
                'phone'                 => '099999999',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'role_id'               => 3,
            ])
            ->assertStatus(403);
    }

public function test_register_requires_authentication_and_manager_is_allowed(): void
    {
        $this->postJson('/api/register', [])->assertStatus(401);

        $manager = $this->createUser(2, 'manager');

        $this->withHeaders($this->bearer($manager))
            ->postJson('/api/register', [
                'full_name'             => 'New Inventory',
                'username'              => 'newinventory',
                'email'                 => 'newinventory@example.com',
                'phone'                 => '099999998',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'role_id'               => 4,
            ])
            ->assertCreated();
    }

    public function test_invalid_login_payload_returns_422(): void
    {
        $this->post('/api/login', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['username', 'password']]);
    }
}
