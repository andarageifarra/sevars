<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\Category;
use App\Models\ClassificationCode;
use App\Models\IncomingLetter;
use App\Models\Retention;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ArchiveMasterSeeder;
use Database\Seeders\ClassificationCodeSeeder;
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

        $this->patchJson("/api/v1/classification-codes/{$parentId}", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->patchJson("/api/v1/classification-codes/{$childId}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/classification-codes?active_only=true&per_page=100')
            ->assertOk()
            ->assertJsonMissing(['id' => $childId]);

        $this->getJson('/api/v1/classification-codes?per_page=100')
            ->assertOk()
            ->assertJsonPath('data.1.parent.title', 'Kepegawaian');
    }

    public function test_standard_classification_seeder_creates_active_three_level_groups_idempotently(): void
    {
        $this->seed(ClassificationCodeSeeder::class);
        $this->seed(ClassificationCodeSeeder::class);

        $root = ClassificationCode::where('code', '400')->firstOrFail();
        $subject = ClassificationCode::where('code', '400.01')->firstOrFail();
        $subSubject = ClassificationCode::where('code', '400.01.01')->firstOrFail();

        $this->assertSame('Kesejahteraan Rakyat', $root->title);
        $this->assertSame($root->id, $subject->parent_id);
        $this->assertSame($subject->id, $subSubject->parent_id);
        $this->assertTrue($root->is_active);
        $this->assertSame(10, ClassificationCode::whereNull('parent_id')->count());
    }

    public function test_archive_classification_filter_includes_all_descendants(): void
    {
        $root = ClassificationCode::factory()->create(['code' => '400', 'title' => 'Kesejahteraan Rakyat']);
        $child = ClassificationCode::factory()->create(['code' => '400.01', 'parent_id' => $root->id]);
        $leaf = ClassificationCode::factory()->create(['code' => '400.01.01', 'parent_id' => $child->id]);
        $other = ClassificationCode::factory()->create(['code' => '800', 'title' => 'Kepegawaian']);
        $category = Category::factory()->create(['name' => 'Kategori utama']);
        $subCategory = Category::factory()->create(['name' => 'Subkategori', 'parent_id' => $category->id]);

        foreach ([$leaf, $other] as $index => $classification) {
            $letter = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
            Archive::factory()->create([
                'archivable_type' => IncomingLetter::class,
                'archivable_id' => $letter->id,
                'category_id' => $index === 0 ? $subCategory->id : null,
                'classification_code_id' => $classification->id,
                'archived_by' => $this->staf->id,
            ]);
        }

        Sanctum::actingAs($this->admin);

        $this->getJson("/api/v1/archives?classification_code_id={$root->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.classification.id', $leaf->id);

        $this->getJson("/api/v1/archives?category_id={$category->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.category.id', $subCategory->id);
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
            'name' => 'Jadwal tanpa klasifikasi',
            'active_years' => 1,
            'inactive_years' => 1,
        ])->assertCreated()->assertJsonPath('data.classification', null);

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

    public function test_archive_master_seeder_sets_the_temporary_general_retention_baseline(): void
    {
        $this->seed(ArchiveMasterSeeder::class);
        $this->seed(ArchiveMasterSeeder::class);

        $retention = Retention::where('name', 'Jadwal Retensi Umum (5 tahun)')->firstOrFail();

        $this->assertSame(2, $retention->active_years);
        $this->assertSame(3, $retention->inactive_years);
        $this->assertSame(Retention::STATUS_ACTIVE, $retention->status);
        $this->assertStringContainsString('standar umum kearsipan pemerintah daerah', $retention->description);
        $this->assertStringContainsString('Bukan Jadwal Retensi Arsip resmi sekolah', $retention->description);
        $this->assertSame(1, Retention::where('name', 'Jadwal Retensi Umum (5 tahun)')->count());
    }
}
