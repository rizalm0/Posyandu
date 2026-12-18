<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private function createKader(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'kader',
            'email' => 'kader@example.test',
            'password' => 'rahasia123',
            'is_active' => true,
        ], $overrides));
    }

    public function test_root_endpoint_is_public(): void
    {
        $this->getJson('/api')
            ->assertOk()
            ->assertJsonPath('name', 'Posyandu Gegersuni API')
            ->assertJsonPath('auth.login', 'POST /api/login');
    }

    public function test_guests_cannot_access_protected_endpoints(): void
    {
        $this->getJson('/api/balita')->assertUnauthorized();
        $this->getJson('/api/orang-tua')->assertUnauthorized();
        $this->getJson('/api/kader')->assertUnauthorized();
        $this->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/balita', [])->assertUnauthorized();
    }

    public function test_active_kader_can_login_and_receive_a_working_token(): void
    {
        $kader = $this->createKader();

        $response = $this->postJson('/api/login', [
            'email' => 'kader@example.test',
            'password' => 'rahasia123',
            'device_name' => 'posyandu-client',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Berhasil masuk.')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $kader->id)
            ->assertJsonPath('user.role', 'kader');

        $token = $response->json('token');
        $this->assertNotEmpty($token);
        $this->assertNotNull($response->json('expires_at'));
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $kader->id,
            'name' => 'posyandu-client',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'kader@example.test');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/balita')
            ->assertOk();
    }

    public function test_login_validates_required_fields(): void
    {
        $this->postJson('/api/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_rejects_wrong_password(): void
    {
        $this->createKader();

        $this->postJson('/api/login', [
            'email' => 'kader@example.test',
            'password' => 'salah-sekali',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_inactive_kader(): void
    {
        $this->createKader(['is_active' => false]);

        $this->postJson('/api/login', [
            'email' => 'kader@example.test',
            'password' => 'rahasia123',
        ])->assertForbidden();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_parent_account(): void
    {
        User::factory()->create([
            'role' => 'parent',
            'email' => 'orangtua@example.test',
            'password' => 'rahasia123',
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'email' => 'orangtua@example.test',
            'password' => 'rahasia123',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'API ini hanya dapat digunakan oleh akun kader. Silakan gunakan portal web untuk akun orang tua.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $this->createKader();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => 'kader@example.test',
                'password' => 'salah-sekali',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'kader@example.test',
            'password' => 'rahasia123',
        ])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $this->createKader();

        $token = $this->postJson('/api/login', [
            'email' => 'kader@example.test',
            'password' => 'rahasia123',
        ])->json('token');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Berhasil keluar.');

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me')
            ->assertUnauthorized();
    }

    public function test_parent_token_cannot_use_kader_endpoints(): void
    {
        $parent = User::factory()->create([
            'role' => 'parent',
            'email' => 'orangtua@example.test',
            'password' => 'rahasia123',
            'is_active' => true,
        ]);

        $token = $parent->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/balita')
            ->assertForbidden()
            ->assertJsonPath('message', 'Akses ditolak. API ini hanya untuk akun kader.');
    }

    public function test_inactive_kader_token_cannot_use_kader_endpoints(): void
    {
        $kader = $this->createKader(['is_active' => false]);
        $token = $kader->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/balita')
            ->assertForbidden();
    }

    public function test_password_is_checked_against_hashed_value(): void
    {
        $kader = $this->createKader();
        $this->assertTrue(Hash::check('rahasia123', $kader->password));

        $this->postJson('/api/login', [
            'email' => 'kader@example.test',
            'password' => 'rahasia123',
        ])->assertOk();
    }
}
