<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_can_login_fetch_profile_and_logout(): void
    {
        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@lynx.id',
            'password' => 'LynxKasir#2026',
            'device_uuid' => '550e8400-e29b-41d4-a716-446655440001',
            'device_name' => 'iPad Kasir 01',
            'platform' => 'ipad',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'kasir@lynx.id')
            ->assertJsonPath('data.user.roles.0.name', 'cashier');

        $token = $loginResponse->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'kasir@lynx.id');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_invalid_login_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@lynx.id',
            'password' => 'WrongPassword123',
        ])->assertStatus(401);
    }

    public function test_role_based_access_control_enforces_permissions(): void
    {
        $baristaToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'barista@lynx.id',
            'password' => 'LynxBarista#2026',
        ])->json('data.token');

        // Barista can view kitchen orders
        $this->withToken($baristaToken)
            ->getJson('/api/v1/kitchen/orders')
            ->assertOk();

        // Barista cannot manage users or view financial reports or create POS transactions
        $this->withToken($baristaToken)
            ->getJson('/api/v1/users')
            ->assertStatus(403);

        $this->withToken($baristaToken)
            ->getJson('/api/v1/reports/sales')
            ->assertStatus(403);

        $this->withToken($baristaToken)
            ->postJson('/api/v1/transactions', [])
            ->assertStatus(403);
    }

    public function test_super_admin_has_full_access_to_users_and_settings(): void
    {
        $superAdminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'superadmin@lynx.id',
            'password' => 'LynxAdmin#2026',
        ])->json('data.token');

        $this->withToken($superAdminToken)
            ->getJson('/api/v1/users')
            ->assertOk();

        $this->withToken($superAdminToken)
            ->getJson('/api/v1/settings')
            ->assertOk();
    }
}
