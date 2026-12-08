<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\Category;
use App\Models\ClassificationCode;
use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use App\Models\Retention;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ArchiveFlowTest extends TestCase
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

    private function masters(): array
    {
        return [
            'category' => Category::factory()->create(),
            'classification' => ClassificationCode::factory()->create(),
            'retention' => Retention::factory()->create(['active_years' => 2, 'inactive_years' => 3]),
        ];
    }

    private function processableIncoming(): IncomingLetter
    {
        return IncomingLetter::factory()->create([
            'status' => IncomingLetter::STATUS_IN_PROGRESS,
            'created_by' => $this->staf->id,
        ]);
    }

    private function retentionPayload(): array
    {
        return ['retention_id' => Retention::factory()->create()->id];
    }

    public function test_guest_cannot_access_archives(): void
    {
        $this->getJson('/api/v1/archives')->assertUnauthorized();
    }

    public function test_staf_archives_incoming_with_schedule(): void
    {
        $m = $this->masters();
        $letter = $this->processableIncoming();
        Sanctum::actingAs($this->staf);

        $response = $this->postJson("/api/v1/incoming-letters/{$letter->id}/archive", [
            'category_id' => $m['category']->id,
            'classification_code_id' => $m['classification']->id,
            'retention_id' => $m['retention']->id,
            'notes' => 'Arsip pengujian.',
        ])->assertCreated();

        $response->assertJsonPath('data.phase', Archive::PHASE_ACTIVE);
        $this->assertSame(IncomingLetter::STATUS_ARCHIVED, $letter->fresh()->status);

        $archive = Archive::firstOrFail();
        $this->assertSame(2, $archive->retention_active_years);
        $this->assertSame(3, $archive->retention_inactive_years);
        $this->assertEquals(
            now()->addYears(5)->toDateString(),
            $archive->expires_at->toDateString()
        );

        // Double archiving is rejected.
        $this->postJson("/api/v1/incoming-letters/{$letter->id}/archive", [])
            ->assertForbidden();
    }

    public function test_archive_requires_processable_state(): void
    {
        $letter = IncomingLetter::factory()->create([
            'status' => IncomingLetter::STATUS_REGISTERED,
            'created_by' => $this->staf->id,
        ]);
        Sanctum::actingAs($this->staf);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/archive", [])
            ->assertForbidden();
        $this->assertDatabaseCount('archives', 0);
    }

    public function test_inactive_retention_rejected(): void
    {
        $letter = $this->processableIncoming();
        $retention = Retention::factory()->create(['status' => Retention::STATUS_INACTIVE]);
        Sanctum::actingAs($this->staf);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/archive", [
            'retention_id' => $retention->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('retention_id');
    }

    public function test_archive_requires_active_retention_schedule(): void
    {
        $letter = $this->processableIncoming();
        Sanctum::actingAs($this->staf);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/archive", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('retention_id');
        $this->assertDatabaseCount('archives', 0);
    }

    public function test_kepala_cannot_archive(): void
    {
        $letter = $this->processableIncoming();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/archive", [])
            ->assertForbidden();
    }

    public function test_staf_archives_issued_outgoing(): void
    {
        $letter = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_ISSUED,
            'created_by' => $this->staf->id,
        ]);
        Sanctum::actingAs($this->staf);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/archive", $this->retentionPayload())
            ->assertCreated()->assertJsonPath('data.phase', Archive::PHASE_ACTIVE);
        $this->assertSame(OutgoingLetter::STATUS_ARCHIVED, $letter->fresh()->status);

        // Unissued letters cannot be archived.
        $draft = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => $this->staf->id,
        ]);
        $this->postJson("/api/v1/outgoing-letters/{$draft->id}/archive", [])
            ->assertForbidden();
    }

    public function test_new_archives_use_classification_and_legacy_category_remains_readable(): void
    {
        $classification = ClassificationCode::factory()->create();
        $category = Category::factory()->create();
        $retention = Retention::factory()->create();
        Sanctum::actingAs($this->staf);

        $incoming = $this->processableIncoming();
        $incomingResponse = $this->postJson("/api/v1/incoming-letters/{$incoming->id}/archive", [
            'classification_code_id' => $classification->id,
            'retention_id' => $retention->id,
        ])->assertCreated();

        $outgoing = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_ISSUED,
            'created_by' => $this->staf->id,
        ]);
        $outgoingResponse = $this->postJson("/api/v1/outgoing-letters/{$outgoing->id}/archive", [
            'classification_code_id' => $classification->id,
            'retention_id' => $retention->id,
        ])->assertCreated();

        foreach ([$incomingResponse, $outgoingResponse] as $response) {
            $archiveId = $response->json('data.id');
            $this->getJson("/api/v1/archives/{$archiveId}")
                ->assertOk()
                ->assertJsonPath('data.classification.id', $classification->id)
                ->assertJsonPath('data.category', null);
        }

        $legacy = $this->processableIncoming();
        $legacyResponse = $this->postJson("/api/v1/incoming-letters/{$legacy->id}/archive", [
            'category_id' => $category->id,
            'retention_id' => $retention->id,
        ])->assertCreated();

        $this->getJson("/api/v1/archives/{$legacyResponse->json('data.id')}")
            ->assertOk()
            ->assertJsonPath('data.category.id', $category->id)
            ->assertJsonPath('data.classification', null);
    }

    public function test_phase_filters(): void
    {
        $m = $this->masters();
        Sanctum::actingAs($this->staf);

        // Active: archived now with a 2+3 schedule.
        $active = $this->processableIncoming();
        $this->postJson("/api/v1/incoming-letters/{$active->id}/archive", [
            'retention_id' => $m['retention']->id,
        ])->assertCreated();

        // Inactive: archived 3 years ago (past the 2-year active window).
        $inactive = $this->processableIncoming();
        $this->postJson("/api/v1/incoming-letters/{$inactive->id}/archive", [
            'retention_id' => $m['retention']->id,
        ])->assertCreated();
        Archive::whereHasMorph('archivable', IncomingLetter::class)
            ->where('archivable_id', $inactive->id)
            ->firstOrFail()
            ->forceFill(['archived_at' => now()->subYears(3)])
            ->save();

        // Expired: archived 6 years ago, expired a year ago.
        $expired = $this->processableIncoming();
        $this->postJson("/api/v1/incoming-letters/{$expired->id}/archive", [
            'retention_id' => $m['retention']->id,
        ])->assertCreated();
        Archive::whereHasMorph('archivable', IncomingLetter::class)
            ->where('archivable_id', $expired->id)
            ->firstOrFail()
            ->forceFill([
                'archived_at' => now()->subYears(6),
                'expires_at' => now()->subYear()->toDateString(),
            ])
            ->save();

        $this->getJson('/api/v1/archives?phase=active')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/archives?phase=inactive')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/archives?phase=expired')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/archives')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_search_type_and_category_filters(): void
    {
        $m = $this->masters();
        Sanctum::actingAs($this->staf);

        $letter = $this->processableIncoming();
        $this->postJson("/api/v1/incoming-letters/{$letter->id}/archive", [
            'category_id' => $m['category']->id,
            'classification_code_id' => $m['classification']->id,
            'retention_id' => $m['retention']->id,
        ])->assertCreated();

        $outgoing = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_ISSUED,
            'subject' => 'ArsipKeluarUnik',
            'category_id' => $m['category']->id,
            'classification_code_id' => $m['classification']->id,
            'created_by' => $this->staf->id,
        ]);
        $otherCategory = Category::factory()->create();
        $otherClassification = ClassificationCode::factory()->create();
        $this->postJson("/api/v1/outgoing-letters/{$outgoing->id}/archive", [
            ...$this->retentionPayload(),
            'category_id' => $otherCategory->id,
            'classification_code_id' => $otherClassification->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.category.id', $m['category']->id)
            ->assertJsonPath('data.classification.id', $m['classification']->id);

        $this->getJson('/api/v1/archives?type=outgoing')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/archives?type=incoming')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/archives?search=ArsipKeluarUnik')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/archives?category_id={$m['category']->id}")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/archives?classification_code_id={$m['classification']->id}")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_year_filter_matches_incoming_and_outgoing_numbering_years(): void
    {
        Sanctum::actingAs($this->staf);

        foreach ([2026, 2027] as $year) {
            $incoming = $this->processableIncoming();
            $incoming->forceFill(['agenda_year' => $year])->save();
            $this->postJson("/api/v1/incoming-letters/{$incoming->id}/archive", $this->retentionPayload())->assertCreated();

            $outgoing = OutgoingLetter::factory()->create([
                'status' => OutgoingLetter::STATUS_ISSUED,
                'official_year' => $year,
                'issued_at' => now()->setYear($year),
                'created_by' => $this->staf->id,
            ]);
            $this->postJson("/api/v1/outgoing-letters/{$outgoing->id}/archive", $this->retentionPayload())->assertCreated();
        }

        $legacyIncoming = $this->processableIncoming();
        $legacyIncoming->forceFill([
            'agenda_year' => null,
            'letter_date' => '2025-04-10',
        ])->save();
        $this->postJson("/api/v1/incoming-letters/{$legacyIncoming->id}/archive", $this->retentionPayload())->assertCreated();

        $legacyOutgoing = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_ISSUED,
            'official_year' => null,
            'issued_at' => '2025-05-10 09:00:00',
            'created_by' => $this->staf->id,
        ]);
        $this->postJson("/api/v1/outgoing-letters/{$legacyOutgoing->id}/archive", $this->retentionPayload())->assertCreated();

        $this->getJson('/api/v1/archives?year=2026')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/archives?year=2027')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/archives?year=2025')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/archives')->assertOk()->assertJsonCount(6, 'data');
    }

    public function test_kepala_archive_visibility_is_scoped(): void
    {
        $m = $this->masters();

        $mine = $this->processableIncoming();
        $mine->dispositions()->forceCreate([
            'from_user_id' => $this->staf->id,
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Mohon arahan.',
            'status' => 'pending',
        ]);
        $other = $this->processableIncoming();

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/incoming-letters/{$mine->id}/archive", [
            'retention_id' => $m['retention']->id,
        ])->assertCreated();
        $this->postJson("/api/v1/incoming-letters/{$other->id}/archive", $this->retentionPayload())->assertCreated();

        Sanctum::actingAs($this->kepala);
        $list = $this->getJson('/api/v1/archives')->assertOk();
        $this->assertCount(1, $list->json('data'));

        $mineArchive = Archive::where('archivable_id', $mine->id)->firstOrFail();
        $otherArchive = Archive::where('archivable_id', $other->id)->firstOrFail();
        $this->getJson("/api/v1/archives/{$mineArchive->id}")->assertOk();
        $this->getJson("/api/v1/archives/{$otherArchive->id}")->assertForbidden();
    }

    public function test_master_delete_preserves_archive_history(): void
    {
        $m = $this->masters();
        $letter = $this->processableIncoming();
        Sanctum::actingAs($this->staf);

        $created = $this->postJson("/api/v1/incoming-letters/{$letter->id}/archive", [
            'category_id' => $m['category']->id,
            'classification_code_id' => $m['classification']->id,
            'retention_id' => $m['retention']->id,
        ])->assertCreated();
        $archiveId = $created->json('data.id');

        // Rule changes never rewrite archived schedules.
        $this->patchJson("/api/v1/retentions/{$m['retention']->id}", [
            'active_years' => 10,
            'inactive_years' => 10,
        ])->assertOk();

        $this->deleteJson("/api/v1/categories/{$m['category']->id}")->assertOk();
        $this->deleteJson("/api/v1/classification-codes/{$m['classification']->id}")->assertOk();
        $this->deleteJson("/api/v1/retentions/{$m['retention']->id}")->assertOk();

        $archive = Archive::findOrFail($archiveId);
        $this->assertNull($archive->category_id);
        $this->assertNull($archive->classification_code_id);
        $this->assertNull($archive->retention_id);
        $this->assertSame(2, $archive->retention_active_years);
        $this->assertSame(3, $archive->retention_inactive_years);

        $this->getJson("/api/v1/archives/{$archiveId}")->assertOk()
            ->assertJsonPath('data.phase', Archive::PHASE_ACTIVE);
    }
}
