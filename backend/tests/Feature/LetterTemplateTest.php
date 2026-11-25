<?php

namespace Tests\Feature;

use App\Models\ClassificationCode;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\LegacySeedDataCleanupSeeder;
use Database\Seeders\LetterTemplateSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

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

    public function test_guest_cannot_access_templates(): void
    {
        $this->getJson('/api/v1/letter-templates')->assertUnauthorized();
        $this->postJson('/api/v1/letter-templates', [])->assertUnauthorized();
    }

    public function test_staf_creates_template_with_extracted_placeholders(): void
    {
        Sanctum::actingAs($this->staf);

        $response = $this->postJson('/api/v1/letter-templates', [
            'name' => 'Surat Tugas',
            'category' => 'Kepegawaian',
            'type' => 'resmi',
            'body' => 'Menugaskan {{nama}} pada {{tanggal}}.',
        ])->assertCreated();

        $response->assertJsonPath('data.placeholders', ['nama', 'tanggal']);
        $response->assertJsonPath('data.status', LetterTemplate::STATUS_ACTIVE);
        $this->assertDatabaseHas('letter_templates', ['name' => 'Surat Tugas']);
    }

    public function test_template_validation(): void
    {
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/letter-templates', ['name' => 'X'])
            ->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->postJson('/api/v1/letter-templates', [
            'name' => 'X',
            'body' => 'Isi',
            'status' => 'bogus',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_kepala_cannot_access_templates(): void
    {
        $template = LetterTemplate::factory()->create(['created_by' => $this->admin->id]);
        Sanctum::actingAs($this->kepala);

        $this->getJson('/api/v1/letter-templates')->assertForbidden();
        $this->getJson("/api/v1/letter-templates/{$template->id}")->assertForbidden();
        $this->postJson('/api/v1/letter-templates', ['name' => 'X', 'body' => 'Y'])->assertForbidden();
        $this->patchJson("/api/v1/letter-templates/{$template->id}", ['name' => 'Y'])->assertForbidden();
        $this->deleteJson("/api/v1/letter-templates/{$template->id}")->assertForbidden();
    }

    public function test_admin_cannot_manage_templates(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/letter-templates', [
            'name' => 'Undangan',
            'body' => 'Yth. {{penerima}}',
        ])->assertForbidden();
    }

    public function test_configured_templates_are_seeded_without_sample_letters(): void
    {
        $this->makeUser(Role::ADMIN, 'andarageifarra@gmail.com');
        $this->makeUser(Role::STAF_TU, 'kikisaputra@gmail.com');

        $this->seed(LetterTemplateSeeder::class);
        $this->seed(LetterTemplateSeeder::class);
        $this->assertSame(28, LetterTemplate::whereNotNull('metadata->official_template_key')->count());
        $this->assertSame(28, LetterTemplate::whereNotNull('metadata->official_template_key')
            ->where('status', LetterTemplate::STATUS_ACTIVE)->count());
        $wordMasters = [
            'surat-dispensasi' => 'Format Dispensasi.docx',
            'surat-edaran' => 'Format Edaran.docx',
            'surat-keterangan-siswa' => 'Format Keterangan Siswa.docx',
            'surat-permohonan' => 'Format Permohonan.docx',
            'surat-perjalanan-dinas' => 'Format SPPD.docx',
            'surat-izin' => 'Format Surat Izin.docx',
            'surat-keterangan-bekerja' => 'Format Surat Keterangan Bekerja.docx',
            'surat-perintah' => 'Format Surat Perintah.docx',
            'surat-undangan' => 'Format Undangan.docx',
        ];
        foreach ($wordMasters as $key => $filename) {
            $template = LetterTemplate::where('metadata->official_template_key', $key)->firstOrFail();
            $this->assertSame('templates/word/'.$filename, $template->metadata['word_template_path']);
            $this->assertFileExists(storage_path('app/'.$template->metadata['word_template_path']));
        }
        $this->assertDatabaseMissing('outgoing_letters', ['registration_number' => 'SEED-OUT-0001']);
        $this->assertEqualsCanonicalizing([
            'Surat Biasa',
            'Nota Dinas',
            'Surat Undangan',
            'Pengumuman',
            'Telaahan Staf',
            'Laporan',
        ], LetterTemplate::whereIn('name', [
            'Surat Biasa',
            'Nota Dinas',
            'Surat Undangan',
            'Pengumuman',
            'Telaahan Staf',
            'Laporan',
        ])->pluck('name')->all());
        $this->assertSame(
            'Pasal 38 ayat (1) Peraturan Gubernur Jawa Barat Nomor 30 Tahun 2018',
            LetterTemplate::where('name', 'Surat Undangan')->firstOrFail()->metadata['legal_reference']
        );
        $this->assertNull(
            LetterTemplate::where('name', 'Berita Acara')->firstOrFail()->metadata['legal_reference']
        );

        $invitation = LetterTemplate::where('name', 'Surat Undangan')->firstOrFail();
        $this->assertStringStartsWith('Dengan hormat,', $invitation->body);
        $this->assertStringNotContainsString('Surat Undangan', $invitation->body);
        $this->assertSame('surat-undangan', $invitation->metadata['official_template_key']);
        $this->assertSame('surat-perjalanan-dinas', LetterTemplate::where('name', 'Surat Perjalanan Dinas (SPPD)')->firstOrFail()->metadata['official_template_key']);
        $this->assertStringContainsString('Pengikut (Nama / NIP / Keterangan)', LetterTemplate::where('name', 'Surat Perjalanan Dinas (SPPD)')->firstOrFail()->body);

        Sanctum::actingAs($this->staf);
        $created = $this->postJson('/api/v1/outgoing-letters', [
            'subject' => 'Undangan rapat',
            'classification_code_id' => ClassificationCode::factory()->create()->id,
            'template_id' => $invitation->id,
            'placeholder_values' => [
                'hari_tanggal' => 'Senin, 27 Oktober 2026',
                'pukul' => '09.00',
                'tempat' => 'Aula',
                'acara' => 'Rapat koordinasi',
                'pengantar_undangan' => 'Kami mengundang Saudara untuk menghadiri kegiatan berikut.',
            ],
        ])->assertCreated();

        $this->assertStringContainsString('Senin, 27 Oktober 2026', $created->json('data.content'));
        $this->assertStringContainsString('Acara: Rapat koordinasi', $created->json('data.content'));
        $this->assertSame('surat-undangan', $created->json('data.template_key'));
        $this->assertStringNotContainsString('Surat Undangan', $created->json('data.content'));
    }

    public function test_template_list_honors_per_page_for_complete_library(): void
    {
        $this->makeUser(Role::ADMIN, 'andarageifarra@gmail.com');
        $this->makeUser(Role::STAF_TU, 'kikisaputra@gmail.com');
        $this->seed(LetterTemplateSeeder::class);
        Sanctum::actingAs($this->staf);

        $this->getJson('/api/v1/letter-templates?per_page=100')->assertOk()
            ->assertJsonCount(28, 'data')
            ->assertJsonPath('meta.per_page', 100);
    }

    public function test_template_details_return_document_content_from_each_original_word_master(): void
    {
        $this->makeUser(Role::ADMIN, 'andarageifarra@gmail.com');
        $this->seed(LetterTemplateSeeder::class);
        Sanctum::actingAs($this->staf);

        $expectedText = [
            'surat-dispensasi' => 'SURAT DISPENSASI',
            'surat-edaran' => 'Perihal',
            'surat-keterangan-siswa' => 'SURAT KETERANGAN',
            'surat-permohonan' => 'Demikian permohonan ini kami sampaikan',
            'surat-perjalanan-dinas' => 'SURAT PERJALANAN DINAS (SPD)',
            'surat-izin' => 'MEMBERIKAN IZIN',
            'surat-keterangan-bekerja' => 'SURAT KETERANGAN BEKERJA',
            'surat-perintah' => 'MEMERINTAHKAN',
            'surat-undangan' => 'Demikian surat  undangan ini kami sampaikan',
        ];

        foreach ($expectedText as $key => $expected) {
            $template = LetterTemplate::where('metadata->official_template_key', $key)->firstOrFail();
            $response = $this->getJson("/api/v1/letter-templates/{$template->id}")->assertOk();
            $response->assertJsonPath('data.metadata.official_template_key', $key);
            $pageSetup = $response->json('data.document_page_setup');
            $this->assertIsArray($pageSetup);
            $this->assertIsNumeric($pageSetup['header_top_mm']);
            $this->assertIsNumeric($pageSetup['header_left_mm']);
            $this->assertIsNumeric($pageSetup['header_height_mm']);
            if ($key !== 'surat-perjalanan-dinas') {
                $this->assertEqualsWithDelta(38.98, $pageSetup['header_height_mm'], 0.02);
            }
            $this->assertCount(
                in_array($key, ['surat-dispensasi', 'surat-perintah'], true) ? 2 : 0,
                $response->json('data.document_variants')
            );
            $this->assertSame($key === 'surat-perjalanan-dinas' ? 'folio' : 'a4', $pageSetup['paper_size']);
            $this->assertSame($key === 'surat-perjalanan-dinas' ? 'landscape' : 'portrait', $pageSetup['orientation']);
            $this->assertEqualsWithDelta(
                $key === 'surat-perjalanan-dinas' ? 330.041 : 210.026,
                $pageSetup['width_mm'],
                0.01
            );
            if (in_array($key, ['surat-izin', 'surat-keterangan-bekerja', 'surat-perintah'], true)) {
                $this->assertLessThan(0, $pageSetup['margin_top_mm']);
                $this->assertEqualsWithDelta(8.565, $pageSetup['header_top_mm'], 0.02);
                $this->assertEqualsWithDelta(
                    $pageSetup['margin_left_mm'] - 0.805,
                    $pageSetup['header_left_mm'],
                    0.02
                );
            }
            $visibleText = html_entity_decode(
                strip_tags($response->json('data.document_html')),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
            $this->assertStringContainsString($expected, $visibleText);
        }

        $edaran = LetterTemplate::where('metadata->official_template_key', 'surat-edaran')->firstOrFail();
        $edaran->forceFill([
            'body' => 'Konten lama di database.',
            'metadata' => ['word_template_path' => 'templates/word/Format Edaran.docx'],
        ])->save();
        $response = $this->getJson("/api/v1/letter-templates/{$edaran->id}")->assertOk();
        $headerHtml = $response->json('data.document_header_html');
        $this->assertNotSame('', $headerHtml);
        $this->assertStringContainsString('<img src="data:image/jpeg;base64,', $headerHtml);
        $this->assertStringContainsString('width:23.037mm;height:31.012mm', $headerHtml);
        $this->assertStringContainsString('overflow:hidden', $headerHtml);
        $this->assertGreaterThan(1, substr_count($headerHtml, '<p'));
        $this->assertStringContainsString('table-layout:fixed', $headerHtml);
        $this->assertStringContainsString('width:24mm', $headerHtml);
        $this->assertStringContainsString('border-bottom:2px solid #000', $headerHtml);
        $this->assertStringContainsString('font-weight:bold', $headerHtml);
        $this->assertStringContainsString('font-family:&quot;', $headerHtml);
        $this->assertStringNotContainsString('font-family:"', $headerHtml);
        $visibleText = html_entity_decode(
            strip_tags($response->json('data.document_html')),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        $this->assertStringContainsString('Demikian surat edaran ini disampaikan', $visibleText);
        $this->assertStringNotContainsString('Konten lama di database.', $visibleText);
    }

    public function test_multi_form_word_masters_expose_separate_individual_and_table_variants(): void
    {
        $this->makeUser(Role::ADMIN, 'andarageifarra@gmail.com');
        $this->seed(LetterTemplateSeeder::class);
        Sanctum::actingAs($this->staf);

        $expectedVariants = [
            'surat-dispensasi' => ['individual_only' => 'Asal Sekolah', 'table_only' => 'NO.'],
            'surat-perintah' => ['individual_only' => 'Gol', 'table_only' => 'JABATAN'],
        ];

        foreach ($expectedVariants as $key => $expected) {
            $template = LetterTemplate::where('metadata->official_template_key', $key)->firstOrFail();
            $listed = $this->getJson('/api/v1/letter-templates?per_page=100')->assertOk();
            $listedTemplate = collect($listed->json('data'))
                ->firstWhere('id', $template->id);
            $this->assertSame([
                ['id' => 'individu', 'label' => 'Format individu'],
                ['id' => 'tabel', 'label' => 'Format tabel'],
            ], $listedTemplate['document_variants']);

            $individual = $this->getJson("/api/v1/letter-templates/{$template->id}?variant=individu")
                ->assertOk()
                ->json('data.document_html');
            $default = $this->getJson("/api/v1/letter-templates/{$template->id}")
                ->assertOk()
                ->json('data.document_html');
            $this->assertSame($individual, $default);
            $this->assertStringContainsString($expected['individual_only'], strip_tags($individual));
            $this->assertStringNotContainsString($expected['table_only'], strip_tags($individual));
            $this->assertStringNotContainsString('page-break-before', $individual);

            $table = $this->getJson("/api/v1/letter-templates/{$template->id}?variant=tabel")
                ->assertOk()
                ->json('data.document_html');
            $this->assertStringContainsString($expected['table_only'], strip_tags($table));
            $this->assertStringContainsString('<table', $table);
            $this->assertStringNotContainsString($expected['individual_only'], strip_tags($table));

            $this->getJson("/api/v1/letter-templates/{$template->id}?variant=unknown")
                ->assertUnprocessable()
                ->assertJsonValidationErrors('variant');
        }
    }

    public function test_word_master_migration_registers_all_nine_templates_idempotently(): void
    {
        $existing = LetterTemplate::factory()->create([
            'name' => 'Surat Edaran',
            'body' => 'Isi lama yang harus tetap tersimpan.',
            'created_by' => $this->staf->id,
            'metadata' => ['official_template_key' => 'surat-edaran'],
        ]);
        $migration = require database_path('migrations/2026_11_24_080000_register_outgoing_word_master_templates.php');

        $migration->up();
        $migration->up();

        $masters = LetterTemplate::whereNotNull('metadata->word_template_path')->get();
        $this->assertCount(9, $masters);
        $this->assertSame('Isi lama yang harus tetap tersimpan.', $existing->fresh()->body);

        foreach ($masters as $template) {
            $this->assertFileExists(storage_path('app/'.$template->metadata['word_template_path']));
        }
    }

    public function test_cleanup_removes_unused_inactive_test_template(): void
    {
        $template = LetterTemplate::factory()->create([
            'name' => 'TEST-QA Template Surat',
            'status' => LetterTemplate::STATUS_INACTIVE,
            'created_by' => $this->staf->id,
        ]);

        $this->seed(LegacySeedDataCleanupSeeder::class);

        $this->assertDatabaseMissing('letter_templates', ['id' => $template->id]);
    }

    public function test_cleanup_preserves_template_referenced_by_existing_letter(): void
    {
        $template = LetterTemplate::factory()->create([
            'name' => 'TEST-QA Template Surat',
            'status' => LetterTemplate::STATUS_INACTIVE,
            'created_by' => $this->staf->id,
        ]);
        OutgoingLetter::factory()->create([
            'template_id' => $template->id,
            'created_by' => $this->staf->id,
        ]);

        $this->seed(LegacySeedDataCleanupSeeder::class);

        $this->assertModelExists($template);
    }

    public function test_deleting_template_preserves_letter_snapshot(): void
    {
        $template = LetterTemplate::factory()->create([
            'body' => 'Tugas {{nama}}.',
            'created_by' => $this->staf->id,
        ]);
        Sanctum::actingAs($this->staf);

        $letter = $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-SNAPSHOT',
            'subject' => 'Snapshot',
            'classification_code_id' => ClassificationCode::factory()->create()->id,
            'template_id' => $template->id,
            'placeholder_values' => ['nama' => 'Budi'],
        ])->assertCreated();

        $this->deleteJson("/api/v1/letter-templates/{$template->id}")->assertOk();

        $fresh = OutgoingLetter::find($letter->json('data.id'));
        $this->assertNull($fresh->template_id);
        $this->assertSame('Tugas Budi.', $fresh->content);
        $this->assertNotNull($fresh->template_name);
    }

    public function test_search_and_filter(): void
    {
        LetterTemplate::factory()->create([
            'name' => 'Surat Tugas Khusus',
            'category' => 'Kepegawaian',
            'status' => LetterTemplate::STATUS_ACTIVE,
            'created_by' => $this->staf->id,
        ]);
        LetterTemplate::factory()->create([
            'name' => 'Arsip Lama',
            'category' => 'Umum',
            'status' => LetterTemplate::STATUS_INACTIVE,
            'created_by' => $this->staf->id,
        ]);

        Sanctum::actingAs($this->staf);

        $this->getJson('/api/v1/letter-templates?search=Tugas')->assertOk()
            ->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/letter-templates?status=inactive')->assertOk()
            ->assertJsonPath('data.0.name', 'Arsip Lama');
    }
}
