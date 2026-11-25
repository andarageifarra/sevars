<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
    }

    public function test_register_creates_pending_user_without_token(): void
    {
        $response = $this->post('/api/v1/register', [
            'name' => 'Budi Staf',
            'email' => 'budi@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'nip' => '199001012015031001',
            'position' => 'Staf TU',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.status', User::STATUS_PENDING)
            ->assertJsonPath('data.role.slug', Role::STAF_TU)
            ->assertJsonPath('data.signature_image_url', null)
            ->assertJsonMissing(['password' => 'password123']);

        $this->assertDatabaseHas('users', [
            'email' => 'budi@gmail.com',
            'status' => User::STATUS_PENDING,
        ]);

        $this->assertArrayNotHasKey('token', $response->json('data', []));
    }

    public function test_register_rejects_privileged_roles(): void
    {
        foreach ([Role::ADMIN, Role::KEPALA_SEKOLAH] as $slug) {
            $this->post('/api/v1/register', [
                'name' => 'Sneaky',
                'email' => "sneaky-{$slug}@gmail.com",
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => $slug,
            ], ['Accept' => 'application/json'])->assertUnprocessable();
        }

        $this->assertDatabaseMissing('users', ['email' => 'sneaky-admin@gmail.com']);
    }

    public function test_register_validates_duplicate_email(): void
    {
        User::factory()->create(['email' => 'dupe@gmail.com']);

        $this->post('/api/v1/register', [
            'name' => 'Dupe',
            'email' => 'dupe@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_register_rejects_non_gmail_addresses(): void
    {
        $this->post('/api/v1/register', [
            'name' => 'Non Gmail',
            'email' => 'user@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_pending_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'pending@example.com',
            'status' => User::STATUS_PENDING,
        ]);

        $this->postJson('/api/v1/login', [
            'email' => 'pending@example.com',
            'password' => 'password',
        ])->assertForbidden()->assertJsonPath('data.status', User::STATUS_PENDING);
    }

    public function test_active_user_login_me_logout_roundtrip(): void
    {
        User::factory()->create([
            'email' => 'active@example.com',
            'status' => User::STATUS_ACTIVE,
        ]);

        $login = $this->postJson('/api/v1/login', [
            'email' => 'active@example.com',
            'password' => 'password',
        ])->assertOk();

        $token = $login->json('data.token');
        $this->assertNotEmpty($token);
        $this->assertSame('Bearer', $login->json('data.token_type'));

        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])
            ->assertOk()
            ->assertJsonPath('data.email', 'active@example.com')
            ->assertJsonPath('data.role.slug', Role::STAF_TU)
            ->assertJsonMissing(['password' => 'password']);

        $this->postJson('/api/v1/logout', [], ['Authorization' => "Bearer {$token}"])
            ->assertOk();

        // Drop cached guards so the revoked token is really re-validated.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])
            ->assertUnauthorized();
    }

    public function test_login_wrong_password_returns_401(): void
    {
        User::factory()->create([
            'email' => 'active@example.com',
            'status' => User::STATUS_ACTIVE,
        ]);

        $this->postJson('/api/v1/login', [
            'email' => 'active@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertJsonMissingPath('data.token');
    }

    public function test_guest_cannot_access_me(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_password_reset_endpoints_are_disabled(): void
    {
        $this->postJson('/api/v1/password/forgot', ['email' => 'user@gmail.com'])
            ->assertNotFound();

        $this->postJson('/api/v1/password/reset', [
            'email' => 'user@gmail.com',
            'token' => 'unused',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertNotFound();
    }
}
