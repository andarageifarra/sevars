<?php

namespace Tests\Feature;

use App\Models\ClassificationCode;
use App\Models\OutgoingLetter;
use App\Models\Retention;
use App\Models\Role;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use setasign\Fpdi\Fpdi;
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
        Storage::fake('public');

        $this->admin = $this->makeUser(Role::ADMIN, 'admin@example.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
        $this->kepala = $this->makeUser(Role::KEPALA_SEKOLAH, 'kepala@example.com');
        $signaturePath = UploadedFile::fake()->image('signature.png')->store('signature-images', 'public');
        $this->kepala->forceFill(['signature_image_path' => $signaturePath])->save();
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
            'classification_code_id' => ClassificationCode::factory()->create()->id,
        ]);

        return $letter;
    }

    public function test_kepala_tte_signs_then_staf_issues_and_archives_letter(): void
    {
        $letter = $this->reviewedLetter();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", ['password' => 'password', 'signature_type' => 'electronic'])
            ->assertOk()
            ->assertJsonPath('data.status', OutgoingLetter::STATUS_SIGNED);

        $signed = $letter->fresh();
        $this->assertSame($this->kepala->id, $signed->approved_by);
        $this->assertSame($this->kepala->id, $signed->signed_by);
        $this->assertNull($signed->letter_number);
        $this->assertNotNull($signed->approved_at);
        $this->assertNotNull($signed->signed_at);

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [])
            ->assertOk()
            ->assertJsonPath('data.status', OutgoingLetter::STATUS_ISSUED);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/archive", [
            'classification_code_id' => $letter->classification_code_id,
            'retention_id' => Retention::factory()->create()->id,
        ])->assertCreated();

        $archived = $letter->fresh();
        $this->assertSame(OutgoingLetter::STATUS_ARCHIVED, $archived->status);
        $this->assertNotNull($archived->letter_number);
        $this->assertNotNull($archived->issued_at);
        $this->assertDatabaseHas('archives', [
            'archivable_type' => OutgoingLetter::class,
            'archivable_id' => $letter->id,
            'classification_code_id' => $letter->classification_code_id,
            'archived_by' => $this->staf->id,
        ]);
        Storage::disk('local')->assertExists("outgoing-letters/final/v5/{$letter->id}.pdf");
        $this->assertDatabaseHas('outgoing_letter_approvals', [
            'outgoing_letter_id' => $letter->id,
            'approver_id' => $this->kepala->id,
            'decision' => 'approved',
        ]);
    }

    public function test_electronic_signing_rejects_missing_signature_until_user_draws_one(): void
    {
        $letter = $this->reviewedLetter();
        $this->kepala->forceFill([
            'signature_image_path' => null,
            'signature_image_data' => null,
        ])->save();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", [
            'password' => 'password',
            'signature_type' => 'electronic',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('signature_image');

        $this->assertSame(OutgoingLetter::STATUS_REVIEWED, $letter->fresh()->status);
    }

    public function test_wet_signing_does_not_require_a_digital_canvas_signature(): void
    {
        $letter = $this->reviewedLetter();
        $this->kepala->forceFill([
            'signature_image_path' => null,
            'signature_image_data' => null,
        ])->save();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", [
            'password' => 'password',
            'signature_type' => 'wet',
        ])->assertOk()
            ->assertJsonPath('data.status', OutgoingLetter::STATUS_APPROVED)
            ->assertJsonPath('data.signature_type', 'wet');
    }

    public function test_wet_signature_requires_pdf_upload_and_does_not_create_tte_qr(): void
    {
        Storage::fake();
        $letter = $this->reviewedLetter();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", [
            'password' => 'password',
            'signature_type' => 'wet',
        ])->assertOk()
            ->assertJsonPath('data.status', OutgoingLetter::STATUS_APPROVED)
            ->assertJsonPath('data.signature_type', 'wet');
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", [
            'password' => 'password',
            'signature_type' => 'wet',
        ])->assertForbidden();

        $this->assertDatabaseMissing('qr_verifications', ['outgoing_letter_id' => $letter->id]);

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signed-document", [
            'file' => UploadedFile::fake()->createWithContent(
                'signed-physical.pdf',
                Pdf::loadHTML('<p>Halaman tanda tangan basah</p>')->setPaper('a4')->output(),
            ),
        ])->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_SIGNED);

        $attachmentPdf = Pdf::loadHTML('<p>Isi lampiran surat</p>')->setPaper('a4')->output();
        Storage::disk('local')->put('outgoing-letters/attachments/support.pdf', $attachmentPdf);
        $letter->forceFill(['attachments' => [[
            'path' => 'outgoing-letters/attachments/support.pdf',
            'name' => 'support.pdf',
            'mime' => 'application/pdf',
            'size' => strlen($attachmentPdf),
        ]]])->save();

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [])
            ->assertOk()
            ->assertJsonPath('data.status', OutgoingLetter::STATUS_ISSUED)
            ->assertJsonPath('data.signature_type', 'wet');

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/archive", [
            'retention_id' => Retention::factory()->create()->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'outgoing');
        $this->assertSame(OutgoingLetter::STATUS_ARCHIVED, $letter->fresh()->status);

        $finalPdf = $this->get("/api/v1/outgoing-letters/{$letter->id}/final-document")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $mergedPath = tempnam(sys_get_temp_dir(), 'sevars-wet-test-');
        $this->assertNotFalse($mergedPath);
        file_put_contents($mergedPath, $finalPdf->streamedContent());
        try {
            $reader = new Fpdi;
            $this->assertSame(2, $reader->setSourceFile($mergedPath));
        } finally {
            unlink($mergedPath);
        }
        $this->getJson("/api/v1/outgoing-letters/{$letter->id}/qr")->assertNotFound();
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
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", ['password' => 'password'])->assertForbidden();
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/reject", ['note' => 'X'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", ['password' => 'password'])->assertForbidden();

        $this->assertSame(OutgoingLetter::STATUS_REVIEWED, $letter->fresh()->status);
    }

    public function test_approve_only_from_reviewed(): void
    {
        $draft = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => $this->staf->id,
        ]);
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/outgoing-letters/{$draft->id}/tte", ['password' => 'password'])->assertForbidden();
        $this->assertSame(OutgoingLetter::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_staf_issues_signed_document_with_unique_official_number_before_archiving(): void
    {
        Storage::fake();
        $letter = $this->reviewedLetter();
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", ['password' => 'password', 'signature_type' => 'electronic'])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_SIGNED);

        $this->assertDatabaseMissing('qr_verifications', ['outgoing_letter_id' => $letter->id]);
        Sanctum::actingAs($this->staf);
        $issue = $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_ISSUED);

        $fresh = $letter->fresh();
        $this->assertNotNull($fresh->letter_number);
        $this->assertNotNull($fresh->issued_at);
        $this->assertDatabaseHas('qr_verifications', [
            'outgoing_letter_id' => $letter->id,
            'is_active' => true,
        ]);
        $this->assertNotNull($fresh->qrVerification?->activated_at);

        $qr = $issue->json('data.qr.code');
        $this->getJson("/api/v1/verify/{$qr}")
            ->assertOk()
            ->assertJsonPath('data.active', true);

        $preview = $this->get("/api/v1/outgoing-letters/{$letter->id}/final-document")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $download = $this->get("/api/v1/outgoing-letters/{$letter->id}/final-document?download=1")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $previewBytes = $preview->streamedContent();
        $this->assertSame($previewBytes, $download->streamedContent());
        $this->assertStringStartsWith('%PDF-', $previewBytes);
        Storage::disk('local')->assertExists("outgoing-letters/final/v5/{$letter->id}.pdf");

        $this->getJson("/api/v1/outgoing-letters/{$letter->id}/qr")
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.activated_at', fn ($value) => $value !== null);
        $this->getJson("/api/v1/verify/{$qr}")
            ->assertOk()
            ->assertJsonPath('data.active', true);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/archive", [
            'classification_code_id' => $letter->classification_code_id,
            'retention_id' => Retention::factory()->create()->id,
        ])->assertCreated();
        $this->assertDatabaseHas('archives', ['archivable_id' => $letter->id, 'archivable_type' => OutgoingLetter::class]);
        $archivedPreview = $this->get("/api/v1/outgoing-letters/{$letter->id}/final-document")
            ->assertOk();
        $this->assertSame($previewBytes, $archivedPreview->streamedContent());

        // Automatically generated official numbers stay unique.
        $letter2 = $this->reviewedLetter();
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$letter2->id}/tte", ['password' => 'password', 'signature_type' => 'electronic'])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_SIGNED);
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter2->id}/issue", [])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_ISSUED);
        $this->assertNotSame($fresh->letter_number, $letter2->fresh()->letter_number);
    }

    public function test_issue_is_available_after_signing_and_cannot_be_repeated(): void
    {
        $letter = $this->reviewedLetter();

        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", ['password' => 'password', 'signature_type' => 'electronic'])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_SIGNED);

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_ISSUED);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [])->assertForbidden();
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/archive", [
            'retention_id' => Retention::factory()->create()->id,
        ])
            ->assertCreated()->assertJsonPath('data.type', 'outgoing');
        $this->assertSame(OutgoingLetter::STATUS_ARCHIVED, $letter->fresh()->status);

        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [])->assertForbidden();
    }

    public function test_final_document_is_unavailable_before_issue_and_keeps_existing_visibility_rules(): void
    {
        $draft = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => $this->staf->id,
        ]);

        Sanctum::actingAs($this->staf);
        $this->get("/api/v1/outgoing-letters/{$draft->id}/final-document")->assertNotFound();

        Sanctum::actingAs($this->kepala);
        $this->get("/api/v1/outgoing-letters/{$draft->id}/final-document")->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->get("/api/v1/outgoing-letters/{$draft->id}/final-document")->assertNotFound();
    }
}
