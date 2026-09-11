<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\BackupService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = $this->makeUser(Role::ADMIN, 'admin@example.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
    }

    private function makeUser(string $roleSlug, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_guest_cannot_access_backups(): void
    {
        $this->getJson('/api/v1/backups')->assertUnauthorized();
        $this->postJson('/api/v1/backups')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_backups(): void
    {
        Sanctum::actingAs($this->staf);
        $this->getJson('/api/v1/backups')->assertForbidden();
        $this->postJson('/api/v1/backups')->assertForbidden();
        $this->getJson('/api/v1/backups/db_sevars_asli-20260101-000000.sql')->assertForbidden();
        $this->deleteJson('/api/v1/backups/db_sevars_asli-20260101-000000.sql')->assertForbidden();
    }

    public function test_admin_lists_backups(): void
    {
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/backups')->assertOk()->assertJsonStructure(['data']);
    }

    public function test_download_rejects_unknown_and_traversal_names(): void
    {
        Sanctum::actingAs($this->admin);

        // Well-formed but nonexistent.
        $this->getJson('/api/v1/backups/db_sevars_asli-20260101-000000.sql')->assertNotFound();

        // Anything outside the server-generated pattern is rejected.
        $this->getJson('/api/v1/backups/other-db.sql')->assertNotFound();
        $this->getJson('/api/v1/backups/.env')->assertNotFound();

        $this->assertNull(BackupService::pathFor('..%2F..%2F.env'));
        $this->assertNull(BackupService::pathFor('../../secret.sql'));
        $this->assertNull(BackupService::pathFor('db_sevars_asli-20260101-000000.sql.bak'));
        $this->assertFalse(BackupService::delete('../../secret.sql'));
    }
}
