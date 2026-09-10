<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApprovalTest extends TestCase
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

    private function reviewedLetter(): OutgoingLetter
    {
        $letter = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_REVIEWED,
            'created_by' => $this->staf->id,
        ]);

        return $letter;
    }

    public function test_kepala_approves_reviewed_letter(): void
    {
        $letter = $this->reviewedLetter();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/approve", ['note' => 'Setuju.'])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_APPROVED);

        $fresh = $letter->fresh();
        $this->assertSame($this->kepala->id, $fresh->approved_by);
        $this->assertNotNull($fresh->approved_at);
        $this->assertDatabaseHas('outgoing_letter_approvals', [
            'outgoing_letter_id' => $letter->id,
            'approver_id' => $this->kepala->id,
            'decision' => 'approved',
        ]);
    }

    public function test_kepala_reject_requires_note(): void
    {
        $letter = $this->reviewedLetter();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/reject", [])
            ->assertUnprocessable()->assertJsonValidationErrors('note');

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/reject", ['note' => 'Perbaiki lampiran.'])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_REJECTED);
    }

    public function test_only_kepala_approves(): void
    {
        $letter = $this->reviewedLetter();

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/approve")->assertForbidden();
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/reject", ['note' => 'X'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/approve")->assertForbidden();

        $this->assertSame(OutgoingLetter::STATUS_REVIEWED, $letter->fresh()->status);
    }

    public function test_approve_only_from_reviewed(): void
    {
        $draft = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => $this->staf->id,
        ]);
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/outgoing-letters/{$draft->id}/approve")->assertForbidden();
        $this->assertSame(OutgoingLetter::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_staf_issues_approved_letter_with_unique_number(): void
    {
        $letter = $this->reviewedLetter();
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/approve")->assertOk();

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [
            'letter_number' => '421/999/SMK11/II/2026',
        ])->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_ISSUED);

        $fresh = $letter->fresh();
        $this->assertSame('421/999/SMK11/II/2026', $fresh->letter_number);
        $this->assertNotNull($fresh->issued_at);
        $this->assertDatabaseHas('qr_verifications', [
            'outgoing_letter_id' => $letter->id,
            'is_active' => false,
        ]);

        // Duplicate official numbers are rejected.
        $letter2 = $this->reviewedLetter();
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$letter2->id}/approve")->assertOk();
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter2->id}/issue", [
            'letter_number' => '421/999/SMK11/II/2026',
        ])->assertUnprocessable()->assertJsonValidationErrors('letter_number');
    }

    public function test_issue_only_by_staf_on_approved(): void
    {
        $letter = $this->reviewedLetter();

        // Not yet approved.
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [
            'letter_number' => '421/1/X/2026',
        ])->assertForbidden();

        // Kepala cannot issue.
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/approve")->assertOk();
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [
            'letter_number' => '421/1/X/2026',
        ])->assertForbidden();
    }
}
