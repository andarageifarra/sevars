<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\Category;
use App\Models\ClassificationCode;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OutgoingLetterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staf;

    private User $staf2;

    private User $kepala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = $this->makeUser(Role::ADMIN, 'admin@example.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
        $this->staf2 = $this->makeUser(Role::STAF_TU, 'staf2@example.com');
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

    private function template(): LetterTemplate
    {
        return LetterTemplate::factory()->create([
            'body' => 'Menugaskan {{nama}} pada {{tanggal}}.',
            'placeholders' => ['nama', 'tanggal'],
            'created_by' => $this->admin->id,
            'metadata' => [
                'official_template_key' => 'surat-edaran',
                'word_template_path' => 'templates/word/Format Edaran.docx',
            ],
        ]);
    }

    private function classificationCode(): ClassificationCode
    {
        return ClassificationCode::factory()->create();
    }

    public function test_guest_cannot_access_letters(): void
    {
        $this->getJson('/api/v1/outgoing-letters')->assertUnauthorized();
        $this->postJson('/api/v1/outgoing-letters', [])->assertUnauthorized();
    }

    public function test_staf_creates_freeform_draft(): void
    {
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-001',
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Surat bebas',
            'content' => 'Isi surat bebas.',
        ])->assertCreated()
            ->assertJsonPath('data.status', OutgoingLetter::STATUS_DRAFT)
            ->assertJsonPath('data.content', 'Isi surat bebas.');

        $this->assertDatabaseHas('outgoing_letters', [
            'registration_number' => 'OUT-'.now()->format('Y').'-0001',
            'created_by' => $this->staf->id,
        ]);
    }

    public function test_classified_agenda_preview_and_outgoing_sequence_follow_archives_without_changing_incoming_numbers(): void
    {
        Sanctum::actingAs($this->staf);
        $category = Category::factory()->create();
        $classification = ClassificationCode::factory()->create(['code' => '800', 'title' => 'SDM']);
        $subclassification = ClassificationCode::factory()->create([
            'parent_id' => $classification->id,
            'code' => '800.01',
            'title' => 'Kepegawaian',
        ]);
        Archive::factory()->create([
            'category_id' => $category->id,
            'classification_code_id' => $subclassification->id,
        ]);

        $this->getJson('/api/v1/outgoing-letters/next-numbers?category_id='.$category->id.'&classification_code_id='.$subclassification->id)
            ->assertOk()
            ->assertJsonPath('data.registration_number', '800.01/0002');

        $created = $this->postJson('/api/v1/outgoing-letters', [
            'category_id' => $category->id,
            'classification_code_id' => $subclassification->id,
            'subject' => 'Surat klasifikasi',
            'content' => 'Isi surat.',
        ])->assertCreated()
            ->assertJsonPath('data.registration_number', '800.01/0002')
            ->assertJsonPath('data.agenda_sequence', 2)
            ->assertJsonPath('data.category_id', $category->id)
            ->assertJsonPath('data.letter_number', null);

        $this->postJson('/api/v1/outgoing-letters', [
            'category_id' => $category->id,
            'classification_code_id' => $subclassification->id,
            'subject' => 'Surat kedua',
            'content' => 'Isi surat.',
        ])->assertCreated()
            ->assertJsonPath('data.registration_number', '800.01/0003');

        $otherClassification = ClassificationCode::factory()->create(['code' => '900']);
        $this->postJson('/api/v1/outgoing-letters', [
            'category_id' => $category->id,
            'classification_code_id' => $otherClassification->id,
            'subject' => 'Surat klasifikasi lain',
            'content' => 'Isi surat.',
        ])->assertCreated()
            ->assertJsonPath('data.registration_number', '900/0001');

        $this->getJson('/api/v1/incoming-letters/next-agenda')
            ->assertOk()
            ->assertJsonPath('data.registration_number', 'IN-'.now()->format('Y').'-0001');
    }

    public function test_changing_draft_classification_allocates_a_number_for_the_new_classification(): void
    {
        Sanctum::actingAs($this->staf);
        $category = Category::factory()->create();
        $firstClassification = ClassificationCode::factory()->create(['code' => '800']);
        $nextClassification = ClassificationCode::factory()->create(['code' => '900']);
        $created = $this->postJson('/api/v1/outgoing-letters', [
            'category_id' => $category->id,
            'classification_code_id' => $firstClassification->id,
            'subject' => 'Draf',
            'content' => 'Isi surat.',
        ])->assertCreated()->assertJsonPath('data.registration_number', '800/0001');

        $this->patchJson('/api/v1/outgoing-letters/'.$created->json('data.id'), [
            'classification_code_id' => $nextClassification->id,
        ])->assertOk()
            ->assertJsonPath('data.registration_number', '900/0001')
            ->assertJsonPath('data.classification_code_id', $nextClassification->id)
            ->assertJsonPath('data.category_id', $category->id);
    }

    public function test_adding_archive_category_to_legacy_draft_switches_to_classification_agenda_number(): void
    {
        Sanctum::actingAs($this->staf);
        $category = Category::factory()->create();
        $classification = ClassificationCode::factory()->create(['code' => '800']);
        $created = $this->postJson('/api/v1/outgoing-letters', [
            'classification_code_id' => $classification->id,
            'subject' => 'Draf lama',
            'content' => 'Isi surat.',
        ])->assertCreated()
            ->assertJsonPath('data.registration_number', 'OUT-'.now()->format('Y').'-0001');

        $this->patchJson('/api/v1/outgoing-letters/'.$created->json('data.id'), [
            'category_id' => $category->id,
        ])->assertOk()
            ->assertJsonPath('data.registration_number', '800/0002')
            ->assertJsonPath('data.category_id', $category->id);
    }

    public function test_kepala_can_view_outgoing_letter_without_document_html_conversion(): void
    {
        $template = LetterTemplate::factory()->create([
            'metadata' => [
                'official_template_key' => 'surat-edaran',
                'word_template_path' => 'templates/word/Format Edaran.docx',
            ],
        ]);
        $letter = OutgoingLetter::factory()->create([
            'template_id' => $template->id,
            'template_key' => 'surat-edaran',
            'status' => OutgoingLetter::STATUS_REVIEWED,
            'content' => '<p>Isi surat.</p>',
        ]);

        Sanctum::actingAs($this->kepala);

        $this->getJson("/api/v1/outgoing-letters/{$letter->id}")
            ->assertOk()
            ->assertJsonPath('data.template.id', $template->id)
            ->assertJsonMissingPath('data.document_header_html')
            ->assertJsonMissingPath('data.document_page_setup');

        $this->getJson("/api/v1/letter-templates/{$template->id}")->assertForbidden();
    }

    public function test_draft_preserves_introductory_and_closing_text_sections(): void
    {
        Sanctum::actingAs($this->staf);

        $created = $this->postJson('/api/v1/outgoing-letters', [
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Undangan',
            'content' => 'Rincian acara.',
            'introductory_text' => 'Sehubungan dengan kegiatan sekolah.',
            'closing_text' => 'Demikian surat ini disampaikan.',
        ])->assertCreated()
            ->assertJsonPath('data.introductory_text', 'Sehubungan dengan kegiatan sekolah.')
            ->assertJsonPath('data.closing_text', 'Demikian surat ini disampaikan.');

        $id = $created->json('data.id');
        $this->patchJson("/api/v1/outgoing-letters/{$id}", [
            'introductory_text' => 'Untuk menindaklanjuti kegiatan.',
        ])->assertOk()
            ->assertJsonPath('data.introductory_text', 'Untuk menindaklanjuti kegiatan.')
            ->assertJsonPath('data.closing_text', 'Demikian surat ini disampaikan.');
    }

    public function test_staf_creates_from_template_with_snapshot(): void
    {
        $template = $this->template();
        Sanctum::actingAs($this->staf);

        $response = $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-002',
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Surat tugas',
            'template_id' => $template->id,
            'placeholder_values' => ['nama' => 'Budi', 'tanggal' => '12 Januari 2026'],
        ])->assertCreated();

        $response->assertJsonPath('data.content', '');
        $response->assertJsonPath('data.template.id', $template->id);
        $response->assertJsonPath('data.template_name', $template->name);
    }

    public function test_html_document_content_is_sanitized_and_preserved(): void
    {
        Sanctum::actingAs($this->staf);

        $response = $this->postJson('/api/v1/outgoing-letters', [
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Surat aman',
            'content' => '<p onclick="alert(1)">Isi langsung<script>alert(2)</script></p>',
        ])->assertCreated();

        $content = $response->json('data.content');
        $this->assertStringContainsString('Isi langsung', $content);
        $this->assertStringNotContainsString('onclick', $content);
        $this->assertStringNotContainsString('<script', $content);
    }

    public function test_word_preview_endpoint_returns_the_selected_raw_master_without_html_injection(): void
    {
        $template = $this->template();
        $template->forceFill([
            'metadata' => [
                'official_template_key' => 'surat-edaran',
                'word_template_path' => 'templates/word/Format Edaran.docx',
            ],
        ])->save();
        Sanctum::actingAs($this->staf);

        $response = $this->post('/api/v1/outgoing-letters/word-preview', [
            'template_id' => $template->id,
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Pratinjau Word',
            'content' => '<p>Konten pratinjau langsung.</p>',
        ]);
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $document = $response->streamedContent();
        $this->assertStringStartsWith('PK', $document);
        $this->assertSame(
            file_get_contents(storage_path('app/templates/word/Format Edaran.docx')),
            $document
        );
    }

    public function test_template_draft_saves_template_fields_and_additional_content_separately_and_in_order(): void
    {
        $template = $this->template();
        $classificationCode = $this->classificationCode();
        Sanctum::actingAs($this->staf);

        $response = $this->postJson('/api/v1/outgoing-letters', [
            'classification_code_id' => $classificationCode->id,
            'subject' => 'Surat tugas',
            'priority' => 'important',
            'security_classification' => 'T',
            'template_id' => $template->id,
            'placeholder_values' => ['nama' => 'Budi', 'tanggal' => '12 Januari 2026'],
            'content' => 'Catatan tambahan operator.',
            'introductory_text' => 'Sehubungan dengan kegiatan sekolah.',
            'closing_text' => 'Demikian untuk diperhatikan.',
            'recipient_name' => 'Siti Aminah',
            'recipient_position' => 'Direktur',
            'recipient_institution' => 'PT Contoh',
            'recipient_address' => 'Jalan Merdeka 1',
            'recipient_alignment' => 'right',
            'attachment_note' => '1 berkas',
        ])->assertCreated();

        $letter = $response->json('data');
        $this->assertSame('Catatan tambahan operator.', $letter['content']);
        $this->assertSame([
            'nama' => 'Budi',
            'tanggal' => '12 Januari 2026',
        ], $letter['placeholder_values']);
        $this->assertSame('Sehubungan dengan kegiatan sekolah.', $letter['introductory_text']);
        $this->assertSame('Demikian untuk diperhatikan.', $letter['closing_text']);
        $this->assertSame('Siti Aminah', $letter['recipient_name']);
        $this->assertSame('Direktur', $letter['recipient_position']);
        $this->assertSame('PT Contoh', $letter['recipient_institution']);
        $this->assertSame('Jalan Merdeka 1', $letter['recipient_address']);
        $this->assertSame('right', $letter['recipient_alignment']);
        $this->assertSame('1 berkas', $letter['attachment_note']);
        $this->assertSame($classificationCode->id, $letter['classification_code_id']);
        $this->assertSame('important', $letter['priority']);
        $this->assertSame('T', $letter['security_classification']);

        $this->assertDatabaseHas('outgoing_letters', [
            'id' => $letter['id'],
            'content' => 'Catatan tambahan operator.',
            'recipient_name' => 'Siti Aminah',
            'recipient_position' => 'Direktur',
            'recipient_institution' => 'PT Contoh',
            'recipient_address' => 'Jalan Merdeka 1',
            'recipient_alignment' => 'right',
            'attachment_note' => '1 berkas',
            'classification_code_id' => $classificationCode->id,
            'priority' => 'important',
            'security_classification' => 'T',
        ]);
    }

    public function test_unknown_placeholder_key_rejected(): void
    {
        $template = $this->template();
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-003',
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'X',
            'template_id' => $template->id,
            'placeholder_values' => ['hacker' => 'y'],
        ])->assertUnprocessable()->assertJsonValidationErrors('placeholder_values');
    }

    public function test_inactive_template_cannot_be_used(): void
    {
        $template = LetterTemplate::factory()->create([
            'status' => LetterTemplate::STATUS_INACTIVE,
            'created_by' => $this->admin->id,
        ]);
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-004',
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'X',
            'template_id' => $template->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('template_id');
    }

    public function test_template_update_does_not_change_old_letters(): void
    {
        $template = $this->template();
        Sanctum::actingAs($this->staf);

        $letter = $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-005',
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Snapshot',
            'template_id' => $template->id,
            'placeholder_values' => ['nama' => 'Budi'],
        ])->assertCreated();

        Sanctum::actingAs($this->staf);
        $this->patchJson("/api/v1/letter-templates/{$template->id}", [
            'body' => 'Isi template yang sama sekali baru.',
        ])->assertOk();

        $fresh = OutgoingLetter::find($letter->json('data.id'));
        $this->assertSame('', $fresh->content);
    }

    public function test_kepala_and_admin_cannot_create_letters(): void
    {
        Sanctum::actingAs($this->kepala);
        $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-K',
            'subject' => 'X',
            'content' => 'Y',
        ])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-A',
            'subject' => 'X',
            'content' => 'Y',
        ])->assertForbidden();
    }

    public function test_submit_and_review_flow(): void
    {
        Sanctum::actingAs($this->staf);
        $created = $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-006',
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Alur',
            'content' => 'Isi.',
        ])->assertCreated();
        $id = $created->json('data.id');

        $this->postJson("/api/v1/outgoing-letters/{$id}/submit")
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_IN_REVIEW);

        // Creator cannot review their own draft.
        $this->postJson("/api/v1/outgoing-letters/{$id}/review", ['decision' => 'approve'])
            ->assertForbidden();

        // Peer reviewer approves.
        Sanctum::actingAs($this->staf2);
        $this->postJson("/api/v1/outgoing-letters/{$id}/review", [
            'decision' => 'approve',
            'note' => 'Sudah baik.',
        ])->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_REVIEWED);

        $this->assertDatabaseHas('outgoing_letter_reviews', [
            'outgoing_letter_id' => $id,
            'reviewer_id' => $this->staf2->id,
            'decision' => 'approve',
        ]);

        // Reviewed letters are frozen for Phase 7.
        Sanctum::actingAs($this->staf);
        $this->patchJson("/api/v1/outgoing-letters/{$id}", ['subject' => 'Diubah'])->assertForbidden();
        $this->deleteJson("/api/v1/outgoing-letters/{$id}")->assertForbidden();
    }

    public function test_reject_requires_note_and_allows_resubmit(): void
    {
        Sanctum::actingAs($this->staf);
        $id = $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-007',
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Ditolak',
            'content' => 'Isi.',
        ])->json('data.id');
        $this->postJson("/api/v1/outgoing-letters/{$id}/submit")->assertOk();

        Sanctum::actingAs($this->staf2);
        $this->postJson("/api/v1/outgoing-letters/{$id}/review", ['decision' => 'reject'])
            ->assertUnprocessable()->assertJsonValidationErrors('note');

        $this->postJson("/api/v1/outgoing-letters/{$id}/review", [
            'decision' => 'reject',
            'note' => 'Perbaiki tanggal.',
        ])->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_REJECTED);

        // Revision + resubmit.
        Sanctum::actingAs($this->staf);
        $this->patchJson("/api/v1/outgoing-letters/{$id}", ['subject' => 'Revisi'])->assertOk();
        $this->postJson("/api/v1/outgoing-letters/{$id}/submit")
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_IN_REVIEW);
    }

    public function test_kepala_cannot_review_and_sees_only_reviewed(): void
    {
        Sanctum::actingAs($this->staf);
        $draftId = $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-008',
            'classification_code_id' => $this->classificationCode()->id,
            'subject' => 'Draf',
            'content' => 'Isi.',
        ])->json('data.id');

        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$draftId}/review", ['decision' => 'approve'])
            ->assertForbidden();
        $this->getJson("/api/v1/outgoing-letters/{$draftId}")->assertForbidden();

        $list = $this->getJson('/api/v1/outgoing-letters')->assertOk();
        $this->assertCount(0, $list->json('data'));

        // After peer review, the letter becomes visible to Kepala.
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$draftId}/submit")->assertOk();
        Sanctum::actingAs($this->staf2);
        $this->postJson("/api/v1/outgoing-letters/{$draftId}/review", ['decision' => 'approve'])->assertOk();

        Sanctum::actingAs($this->kepala);
        $this->getJson("/api/v1/outgoing-letters/{$draftId}")->assertOk();
    }

    public function test_validation_and_duplicate_registration(): void
    {
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-009',
            'subject' => 'Tanpa isi dan tanpa template',
            'classification_code_id' => $this->classificationCode()->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('content');

        OutgoingLetter::factory()->create([
            'registration_number' => 'OUT-DUPE',
            'created_by' => $this->staf->id,
        ]);
        $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-DUPE',
            'subject' => 'X',
            'content' => 'Y',
            'classification_code_id' => $this->classificationCode()->id,
        ])->assertCreated()->assertJsonPath('data.registration_number', 'OUT-'.now()->format('Y').'-0001');
    }
}
