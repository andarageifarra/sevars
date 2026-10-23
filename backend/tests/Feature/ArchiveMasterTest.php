<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ClassificationCode;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ArchiveMasterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staf;

    private User $kepala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = $this->makeUser(Role::ADMIN, 'admin@example.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
        $this->kepala = $this->makeUser(Role::KEPALA_SEKOLAH, 'kepala@example.com');
    }

    private function makeUser(string $roleSlug, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_guest_cannot_access_masters(): void
    {
        $this->getJson('/api/v1/categories')->assertUnauthorized();
        $this->getJson('/api/v1/classification-codes')->assertUnauthorized();
        $this->getJson('/api/v1/retentions')->assertUnauthorized();
    }

    public function test_staf_manages_category(): void
    {
        Sanctum::actingAs($this->staf);

        $created = $this->postJson('/api/v1/categories', [
            'name' => 'Keuangan',
            'code' => 'KU',
        ])->assertCreated();
        $id = $created->json('data.id');

        $this->postJson('/api/v1/categories', ['name' => 'Keuangan'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->patchJson("/api/v1/categories/{$id}", ['description' => 'Anggaran.'])
            ->assertOk()->assertJsonPath('data.description', 'Anggaran.');

        $this->deleteJson("/api/v1/categories/{$id}")->assertOk();
        $this->assertDatabaseMissing('categories', ['id' => $id]);
    }

    public function test_category_can_be_nested_and_cannot_be_parented_to_its_descendant(): void
    {
        Sanctum::actingAs($this->staf);
        $parent = $this->postJson('/api/v1/categories', ['name' => 'Keuangan'])
            ->assertCreated();
        $parentId = $parent->json('data.id');
        $child = $this->postJson('/api/v1/categories', [
            'name' => 'Belanja',
            'parent_id' => $parentId,
        ])->assertCreated()
            ->assertJsonPath('data.parent_id', $parentId)
            ->assertJsonPath('data.parent.name', 'Keuangan');
        $childId = $child->json('data.id');

        $this->patchJson("/api/v1/categories/{$parentId}", ['parent_id' => $childId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');

        $this->getJson('/api/v1/categories?per_page=100')
            ->assertOk()
            ->assertJsonPath('data.0.parent.name', 'Keuangan');
    }

    public function test_kepala_read_only_on_masters(): void
    {
        $category = Category::factory()->create();
        Sanctum::actingAs($this->kepala);

        $this->getJson('/api/v1/categories')->assertOk();
        $this->getJson("/api/v1/categories/{$category->id}")->assertOk();
        $this->postJson('/api/v1/categories', ['name' => 'X'])->assertForbidden();
        $this->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Y'])->assertForbidden();
        $this->deleteJson("/api/v1/categories/{$category->id}")->assertForbidden();
    }

    public function test_classification_crud_and_uniqueness(): void
    {
        Sanctum::actingAs($this->admin);

        $created = $this->postJson('/api/v1/classification-codes', [
            'code' => 'UM.01',
            'title' => 'Umum',
        ])->assertCreated();
        $id = $created->json('data.id');

        $this->postJson('/api/v1/classification-codes', ['code' => 'UM.01', 'title' => 'Dupe'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->getJson('/api/v1/classification-codes?search=UM.')->assertOk()
            ->assertJsonCount(1, 'data');

        $this->deleteJson("/api/v1/classification-codes/{$id}")->assertOk();
    }

    public function test_classification_codes_support_nested_hierarchy_and_reject_cycles(): void
    {
        Sanctum::actingAs($this->admin);

        $parent = $this->postJson('/api/v1/classification-codes', [
            'code' => 'KEP',
            'title' => 'Kepegawaian',
        ])->assertCreated();
        $parentId = $parent->json('data.id');
        $child = $this->postJson('/api/v1/classification-codes', [
            'code' => 'KEP.01',
            'title' => 'Pengangkatan',
            'parent_id' => $parentId,
        ])->assertCreated()
            ->assertJsonPath('data.parent_id', $parentId)
            ->assertJsonPath('data.parent.code', 'KEP');
        $childId = $child->json('data.id');

        $this->patchJson("/api/v1/classification-codes/{$parentId}", [
            'parent_id' => $childId,
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_id');

        $this->getJson('/api/v1/classification-codes?per_page=100')
            ->assertOk()
            ->assertJsonPath('data.1.parent.title', 'Kepegawaian');
    }

    public function test_retention_crud_with_schedule(): void
    {
        Sanctum::actingAs($this->staf);
        $code = ClassificationCode::factory()->create();

        $created = $this->postJson('/api/v1/retentions', [
            'name' => 'Jadwal 5 tahun',
            'classification_code_id' => $code->id,
            'active_years' => 2,
            'inactive_years' => 3,
        ])->assertCreated()
            ->assertJsonPath('data.total_years', 5)
            ->assertJsonPath('data.status', 'active');

        $id = $created->json('data.id');

        $this->postJson('/api/v1/retentions', [
            'name' => 'Invalid',
            'active_years' => -1,
            'inactive_years' => 200,
        ])->assertUnprocessable();

        $this->patchJson("/api/v1/retentions/{$id}", ['status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.status', 'inactive');

        Sanctum::actingAs($this->kepala);
        $this->postJson('/api/v1/retentions', [
            'name' => 'X',
            'active_years' => 1,
            'inactive_years' => 1,
        ])->assertForbidden();
    }
}
