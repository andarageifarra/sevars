<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');

        $this->admin = $this->makeUser(Role::ADMIN, 'admin@example.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
    }

    private function makeUser(string $roleSlug, string $email, array $overrides = []): User
    {
        $roleId = Role::where('slug', $roleSlug)->value('id');

        return User::factory()->create(array_merge([
            'email' => $email,
            'role_id' => $roleId,
            'status' => User::STATUS_ACTIVE,
        ], $overrides));
    }

    public function test_roles_reference_endpoint(): void
    {
        $this->getJson('/api/v1/roles')->assertUnauthorized();

        Sanctum::actingAs($this->staf);
        $this->getJson('/api/v1/roles')->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_non_admin_cannot_list_users(): void
    {
        Sanctum::actingAs($this->staf);

        $this->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_admin_lists_users_with_pagination(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page']]);
    }

    public function test_admin_filters_pending_queue(): void
    {
        $this->makeUser(Role::STAF_TU, 'waiting@example.com', ['status' => User::STATUS_PENDING]);
        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/users?status=pending')->assertOk();

        $this->assertNotEmpty($response->json('data'));
        foreach ($response->json('data') as $row) {
            $this->assertSame(User::STATUS_PENDING, $row['status']);
        }
    }

    public function test_admin_approves_pending_user_who_can_then_login(): void
    {
        $pending = $this->makeUser(Role::STAF_TU, 'waiting@example.com', [
            'status' => User::STATUS_PENDING,
        ]);
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/v1/users/{$pending->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', User::STATUS_ACTIVE);

        $this->assertSame($this->admin->id, $pending->fresh()->approved_by);
        $this->assertNotNull($pending->fresh()->approved_at);

        // Factory default password is "password".
        $this->postJson('/api/v1/login', [
            'email' => 'waiting@example.com',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('data.token_type', 'Bearer');
    }

    public function test_non_admin_cannot_approve(): void
    {
        $pending = $this->makeUser(Role::STAF_TU, 'waiting@example.com', [
            'status' => User::STATUS_PENDING,
        ]);
        Sanctum::actingAs($this->staf);

        $this->patchJson("/api/v1/users/{$pending->id}/approve")->assertForbidden();
        $this->assertSame(User::STATUS_PENDING, $pending->fresh()->status);
    }

    public function test_admin_cannot_suspend_self(): void
    {
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/v1/users/{$this->admin->id}/suspend")->assertForbidden();
        $this->assertSame(User::STATUS_ACTIVE, $this->admin->fresh()->status);
    }

    public function test_suspend_revokes_sessions_and_blocks_login(): void
    {
        $token = $this->staf->createToken('sevars-token')->plainTextToken;

        // Authenticate the admin with a real token (actingAs would mask
        // the revoked-token check below).
        $adminLogin = $this->postJson('/api/v1/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertOk();
        $adminToken = $adminLogin->json('data.token');

        $this->patchJson(
            "/api/v1/users/{$this->staf->id}/suspend",
            [],
            ['Authorization' => "Bearer {$adminToken}"]
        )->assertOk()->assertJsonPath('data.status', User::STATUS_SUSPENDED);

        // Drop cached guards so the revoked token is really re-validated.
        $this->app['auth']->forgetGuards();

        // Old token is dead.
        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])
            ->assertUnauthorized();

        // Password login is blocked.
        $this->postJson('/api/v1/login', [
            'email' => 'staf@example.com',
            'password' => 'password',
        ])->assertForbidden();
    }

    public function test_user_cannot_escalate_own_role(): void
    {
        Sanctum::actingAs($this->staf);
        $adminRoleId = Role::where('slug', Role::ADMIN)->value('id');

        $this->patchJson("/api/v1/users/{$this->staf->id}", [
            'name' => 'Updated Name',
            'role_id' => $adminRoleId,
            'status' => User::STATUS_ACTIVE,
        ])->assertOk()->assertJsonPath('data.name', 'Updated Name');

        $fresh = $this->staf->fresh();
        $this->assertSame(Role::STAF_TU, $fresh->role->slug);
    }

    public function test_admin_can_create_kepala_account(): void
    {
        Sanctum::actingAs($this->admin);
        $kepalaRoleId = Role::where('slug', Role::KEPALA_SEKOLAH)->value('id');

        $this->post('/api/v1/users', [
            'name' => 'Kepala Sekolah',
            'email' => 'kepala@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role_id' => $kepalaRoleId,
            'nip' => '197704102011011001',
            'rank_grade' => 'Pangkat/Golongan',
            'position' => 'Kepala Sekolah',
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', User::STATUS_ACTIVE)
            ->assertJsonPath('data.nip', '197704102011011001')
            ->assertJsonPath('data.rank_grade', 'Pangkat/Golongan')
            ->assertJsonPath('data.signature_image_url', null);

        $this->postJson('/api/v1/login', [
            'email' => 'kepala@gmail.com',
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_admin_cannot_create_account_with_non_gmail_address(): void
    {
        Sanctum::actingAs($this->admin);

        $this->post('/api/v1/users', [
            'name' => 'Non Gmail',
            'email' => 'user@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role_id' => Role::where('slug', Role::STAF_TU)->value('id'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_user_can_save_png_signature_data_from_signature_pad(): void
    {
        Sanctum::actingAs($this->staf);
        $image = UploadedFile::fake()->image('signature.png')->get();
        $signatureData = 'data:image/png;base64,'.base64_encode($image);

        $this->postJson("/api/v1/users/{$this->staf->id}/signature-image", [
            'signature_data' => $signatureData,
        ])->assertOk()
            ->assertJsonPath('data.signature_image_url', $signatureData);

        $this->assertDatabaseHas('users', [
            'id' => $this->staf->id,
            'signature_image_data' => $signatureData,
            'signature_image_path' => null,
        ]);
        $this->assertTrue($this->staf->fresh()->hasSignature());
    }

    public function test_user_cannot_save_invalid_signature_data(): void
    {
        Sanctum::actingAs($this->staf);

        $this->postJson("/api/v1/users/{$this->staf->id}/signature-image", [
            'signature_data' => 'data:image/png;base64,not-a-png',
        ])->assertUnprocessable()->assertJsonValidationErrors('signature_data');
    }

    public function test_admin_cannot_update_account_to_non_gmail_address(): void
    {
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/v1/users/{$this->staf->id}", [
            'email' => 'staf@example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }
}
