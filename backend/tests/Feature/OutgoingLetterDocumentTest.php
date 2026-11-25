<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Models\QrVerification;
use App\Models\User;
use App\Services\OutgoingLetterDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OutgoingLetterDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_view_renders_document_sections_in_print_order(): void
    {
        $letter = new OutgoingLetter([
            'letter_number' => '421/12/SMK11/X/2026',
            'attachment_note' => '1 berkas',
            'subject' => 'Undangan',
            'content' => 'Mohon kehadirannya.',
            'introductory_text' => 'Sehubungan dengan kegiatan sekolah.',
            'closing_text' => 'Demikian surat ini disampaikan.',
            'issued_at' => '2026-10-29 10:00:00',
            'recipient_name' => 'Siti Aminah',
            'recipient_position' => 'Direktur',
        ]);
        $html = view('documents.outgoing-letter', [
            'letter' => $letter,
            'issuedDate' => '29 Oktober 2026',
            'approverName' => 'Kepala Sekolah',
            'approverPosition' => 'Kepala Sekolah',
            'approverNip' => null,
            'approverRankGrade' => null,
            'letterheadSealDataUri' => '',
            'qrDataUri' => '',
            'signatureDataUri' => null,
            'verificationUrl' => '',
            'verificationCode' => 'SEVARS-TEST',
        ])->render();
        $orderedSections = array_map(
            static fn (string $text): int|false => strpos($html, $text),
            ['29 Oktober 2026', 'Nomor', 'Lampiran', 'Perihal', 'Yth. Siti Aminah', 'Sehubungan dengan kegiatan sekolah.', 'Mohon kehadirannya.', 'Demikian surat ini disampaikan.', 'Hormat kami,']
        );
        $this->assertNotContains(false, $orderedSections);
        $sortedSections = $orderedSections;
        sort($sortedSections);
        $this->assertSame($sortedSections, $orderedSections);
        $this->assertStringContainsString('.letter-content { margin: 0 0 8px;', $html);
        $this->assertStringContainsString('Verifikasi TTE', $html);
        $this->assertStringContainsString('class="signature-verification"', $html);
    }

    public function test_pdf_view_renders_original_master_header_for_document_html(): void
    {
        $letter = new OutgoingLetter([
            'template_key' => 'surat-edaran',
            'content' => '<p>Isi dokumen asli.</p>',
            'subject' => 'Edaran',
        ]);
        $masterHeaderHtml = '<p>KOP MASTER ASLI</p>';

        $html = view('documents.outgoing-letter', [
            'letter' => $letter,
            'issuedDate' => '29 Oktober 2026',
            'approverName' => 'Kepala Sekolah',
            'approverPosition' => 'Kepala Sekolah',
            'approverNip' => null,
            'approverRankGrade' => null,
            'letterheadSealDataUri' => '',
            'qrDataUri' => '',
            'signatureDataUri' => null,
            'verificationUrl' => '',
            'verificationCode' => 'SEVARS-TEST',
            'masterHeaderHtml' => $masterHeaderHtml,
        ])->render();

        $this->assertStringContainsString('<div class="master-document-header">'.$masterHeaderHtml.'</div>', $html);
        $this->assertStringContainsString('Isi dokumen asli.', $html);
        $this->assertStringNotContainsString('class="letterhead"', $html);
    }

    public function test_final_pdf_is_generated_with_official_letterhead_seal_asset(): void
    {
        Storage::fake('local');
        $letter = OutgoingLetter::factory()->create([
            'letter_number' => '421/12/SMK11/X/2026',
            'content' => str_repeat("Kalimat surat resmi untuk menguji halaman lanjutan.\n", 600),
            'issued_at' => now(),
        ]);
        QrVerification::forceCreate([
            'outgoing_letter_id' => $letter->id,
            'code' => 'SEVARS-TESTCODE01',
            'is_active' => true,
            'activated_at' => now(),
        ]);

        $path = app(OutgoingLetterDocumentService::class)->ensureStored($letter);

        Storage::disk('local')->assertExists($path);
        $pdf = Storage::disk('local')->get($path);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(1, preg_match('~/MediaBox\s+\[([\d.]+)\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)\]~', $pdf, $pageSize));
        $this->assertEqualsWithDelta(0, (float) $pageSize[1], 0.001);
        $this->assertEqualsWithDelta(0, (float) $pageSize[2], 0.001);
        $this->assertEqualsWithDelta(609.4488, (float) $pageSize[3], 0.001);
        $this->assertEqualsWithDelta(935.4331, (float) $pageSize[4], 0.001);
        $this->assertGreaterThan(1, preg_match_all('~/Type\s*/Page\b~', $pdf));
    }

    public function test_sppd_pdf_uses_landscape_pages_and_current_signer(): void
    {
        Storage::fake('local');
        $letter = OutgoingLetter::factory()->create([
            'letter_number' => '800/12/SMKN11/XI/2026',
            'issued_at' => now(),
            'template_key' => 'surat-perjalanan-dinas',
            'placeholder_values' => [
                'nama_pegawai' => 'Rina Purnamasari',
                'nip_pegawai' => '198201012010012003',
                'maksud_perjalanan' => 'Koordinasi kegiatan',
                'tempat_berangkat' => 'Bandung',
                'tempat_tujuan' => 'Cirebon',
            ],
        ]);
        $letter->setRelation('signer', new User([
            'name' => 'SRI WAHYUNI',
            'position' => 'Kepala Sekolah',
            'nip' => '197001012000012001',
        ]));
        QrVerification::forceCreate([
            'outgoing_letter_id' => $letter->id,
            'code' => 'SEVARS-SPPDTEST01',
            'is_active' => true,
            'activated_at' => now(),
        ]);

        $path = app(OutgoingLetterDocumentService::class)->ensureStored($letter);
        $pdf = Storage::disk('local')->get($path);

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(1, preg_match('~/MediaBox\s+\[([\d.]+)\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)\]~', $pdf, $pageSize));
        $this->assertEqualsWithDelta(935.4331, (float) $pageSize[3], 0.001);
        $this->assertEqualsWithDelta(609.4488, (float) $pageSize[4], 0.001);
        $this->assertSame(2, preg_match_all('~/Type\s*/Page\b~', $pdf));
    }

    public function test_final_pdf_embeds_canvas_signature_png(): void
    {
        Storage::fake('local');
        $letter = OutgoingLetter::factory()->create([
            'letter_number' => '421/12/SMK11/X/2026',
            'issued_at' => now(),
        ]);
        $signer = new User(['name' => 'Kepala Sekolah']);
        $signer->forceFill([
            'signature_image_data' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('logo_11.png'))),
        ]);
        $letter->setRelation('signer', $signer);
        QrVerification::forceCreate([
            'outgoing_letter_id' => $letter->id,
            'code' => 'SEVARS-TESTCODE02',
            'is_active' => true,
            'activated_at' => now(),
        ]);

        $path = app(OutgoingLetterDocumentService::class)->ensureStored($letter);
        $pdf = Storage::disk('local')->get($path);

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(1, preg_match_all('~/Subtype\s*/Image\b~', $pdf));
    }
}
