<?php

namespace Tests\Feature;

use App\Models\ClassificationCode;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\User;
use App\Services\OutgoingLetterWordDocumentService;
use Database\Seeders\LetterTemplateSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;
use ZipArchive;

class LetterTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staf;

    private User $kepala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = $this->makeUser(Role::ADMIN, 'admin.sevars@gmail.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf.sevars@gmail.com');
        $this->kepala = $this->makeUser(Role::KEPALA_SEKOLAH, 'kepala.sevars@gmail.com');
    }

    private function makeUser(string $roleSlug, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function docxUpload(string $path, string $name): UploadedFile
    {
        return new UploadedFile(
            $path,
            $name,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            UPLOAD_ERR_OK,
            true
        );
    }

    private function makeDocx(string $text): string
    {
        $word = new PhpWord;
        $word->addSection()->addText($text);
        $path = tempnam(sys_get_temp_dir(), 'letter-template-');
        if ($path === false) {
            throw new \RuntimeException('Temporary DOCX could not be created.');
        }
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return $path;
    }

    public function test_guest_cannot_access_templates(): void
    {
        $this->getJson('/api/v1/letter-templates')->assertUnauthorized();
        $this->postJson('/api/v1/letter-templates', [])->assertUnauthorized();
    }

    public function test_template_creation_requires_a_raw_docx_upload(): void
    {
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/letter-templates', [
            'name' => 'Surat Tugas',
            'category' => 'Kepegawaian',
            'body' => 'Menugaskan {{nama}} pada {{tanggal}}.',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('docx_file');
    }

    public function test_template_validation_rejects_non_docx_uploads(): void
    {
        Sanctum::actingAs($this->staf);
        $path = tempnam(sys_get_temp_dir(), 'not-a-docx-');
        $this->assertNotFalse($path);
        file_put_contents($path, 'not a docx');

        try {
            $this->post('/api/v1/letter-templates', [
                'name' => 'Invalid',
                'docx_file' => new UploadedFile($path, 'invalid.txt', 'text/plain', UPLOAD_ERR_OK, true),
            ], ['Accept' => 'application/json'])->assertUnprocessable()
                ->assertJsonValidationErrors('docx_file');
        } finally {
            unlink($path);
        }
    }

    public function test_uploaded_docx_is_stored_as_is_and_detail_has_no_html_document(): void
    {
        Sanctum::actingAs($this->staf);
        Storage::fake('local');
        $word = new PhpWord;
        $word->addSection()->addText('Number: ${letter_number} Subject: ${subject}');
        $source = tempnam(sys_get_temp_dir(), 'raw-docx-upload-');
        $this->assertNotFalse($source);
        IOFactory::createWriter($word, 'Word2007')->save($source);

        try {
            $original = file_get_contents($source);
            $created = $this->post('/api/v1/letter-templates', [
                'name' => 'Template Surat',
                'category' => 'Undangan Kedinasan',
                'docx_file' => $this->docxUpload($source, 'template.docx'),
            ], ['Accept' => 'application/json'])->assertCreated();

            $storedPath = $created->json('data.metadata.word_template_path');
            $this->assertStringStartsWith('templates/uploads/', $storedPath);
            Storage::disk('local')->assertExists($storedPath);
            $this->assertSame($original, Storage::disk('local')->get($storedPath));
            $this->assertSame(['letter_number', 'subject'], $created->json('data.placeholders'));
            $created->assertJsonMissingPath('data.body');

            $detail = $this->getJson('/api/v1/letter-templates/'.$created->json('data.id'))
                ->assertOk();
            $detail->assertJsonPath('data.is_uploaded_docx', true);
            $detail->assertJsonMissingPath('data.document_html');
            $detail->assertJsonMissingPath('data.document_header_html');
            $detail->assertJsonMissingPath('data.document_page_setup');
        } finally {
            unlink($source);
        }
    }

    public function test_outgoing_letter_keeps_the_uploaded_docx_version_used_when_it_was_created(): void
    {
        Sanctum::actingAs($this->staf);
        Storage::fake('local');
        $originalSource = $this->makeDocx('Original version: ${subject}');
        $replacementSource = $this->makeDocx('Replacement version: ${subject}');

        try {
            $template = $this->post('/api/v1/letter-templates', [
                'name' => 'Template Surat Keluar',
                'category' => 'Undangan Kedinasan',
                'docx_file' => $this->docxUpload($originalSource, 'original.docx'),
            ], ['Accept' => 'application/json'])->assertCreated();

            $created = $this->postJson('/api/v1/outgoing-letters', [
                'subject' => 'Surat versi lama',
                'classification_code_id' => ClassificationCode::factory()->create()->id,
                'template_id' => $template->json('data.id'),
            ])->assertCreated();
            $letter = OutgoingLetter::findOrFail($created->json('data.id'));
            $originalStoredPath = $letter->template_source_path;
            $this->assertStringStartsWith('templates/uploads/', $originalStoredPath);

            $this->post('/api/v1/letter-templates/'.$template->json('data.id'), [
                '_method' => 'PATCH',
                'docx_file' => $this->docxUpload($replacementSource, 'replacement.docx'),
            ], ['Accept' => 'application/json'])->assertOk();
            Storage::disk('local')->assertExists($originalStoredPath);

            $document = app(OutgoingLetterWordDocumentService::class)
                ->generate($letter->fresh());
            $documentPath = tempnam(sys_get_temp_dir(), 'template-version-export-');
            $this->assertNotFalse($documentPath);
            file_put_contents($documentPath, $document);
            $zip = new ZipArchive;
            try {
                $this->assertTrue($zip->open($documentPath));
                $xml = (string) $zip->getFromName('word/document.xml');
                $this->assertStringContainsString('Original version:', $xml);
                $this->assertStringContainsString('Surat versi lama', $xml);
                $this->assertStringNotContainsString('Replacement version:', $xml);
            } finally {
                $zip->close();
                unlink($documentPath);
            }
        } finally {
            unlink($originalSource);
            unlink($replacementSource);
        }
    }

    public function test_legacy_body_templates_are_hidden_and_cannot_create_new_letters(): void
    {
        $legacy = LetterTemplate::factory()->create([
            'name' => 'Legacy body template',
            'body' => 'Legacy {{field}}',
            'created_by' => $this->staf->id,
        ]);
        Sanctum::actingAs($this->staf);

        $this->getJson('/api/v1/letter-templates')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/outgoing-letters', [
            'template_id' => $legacy->id,
            'subject' => 'Legacy',
            'classification_code_id' => ClassificationCode::factory()->create()->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('template_id');
    }

    public function test_kepala_cannot_manage_templates(): void
    {
        Sanctum::actingAs($this->kepala);

        $this->getJson('/api/v1/letter-templates')->assertForbidden();
        $this->postJson('/api/v1/letter-templates', ['name' => 'X'])->assertForbidden();
    }

    public function test_admin_can_create_update_and_delete_a_docx_template(): void
    {
        Sanctum::actingAs($this->admin);
        Storage::fake('local');
        $source = storage_path('app/templates/word/Format Surat Keterangan Bekerja.docx');

        $template = $this->post('/api/v1/letter-templates', [
            'name' => 'Undangan',
            'category' => 'Undangan Kedinasan',
            'docx_file' => $this->docxUpload($source, 'undangan.docx'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->patchJson('/api/v1/letter-templates/'.$template->json('data.id'), [
            'name' => 'Undangan Resmi',
            'category' => 'Naskah Dinas Umum',
        ])->assertOk();

        $this->deleteJson('/api/v1/letter-templates/'.$template->json('data.id'))->assertOk();
    }

    public function test_seeded_word_masters_are_the_only_templates_listed(): void
    {
        $this->makeUser(Role::ADMIN, 'andarageifarra@gmail.com');
        $this->makeUser(Role::STAF_TU, 'kikisaputra@gmail.com');
        $this->seed(LetterTemplateSeeder::class);
        Sanctum::actingAs($this->staf);

        $response = $this->getJson('/api/v1/letter-templates?per_page=100')->assertOk();
        $response->assertJsonCount(9, 'data');
        foreach ($response->json('data') as $template) {
            $this->assertNotEmpty($template['metadata']['word_template_path'] ?? null);
            $this->assertArrayNotHasKey('body', $template);
        }
    }
}
