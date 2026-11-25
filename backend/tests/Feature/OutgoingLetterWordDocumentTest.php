<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Models\QrVerification;
use App\Models\User;
use App\Services\OutgoingLetterMasterTemplateService;
use App\Services\OutgoingLetterTextFormatter;
use App\Services\OutgoingLetterWordDocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class OutgoingLetterWordDocumentTest extends TestCase
{
    public function test_nine_original_word_masters_are_valid_and_mapped_to_their_template_keys(): void
    {
        $masters = [
            'surat-dispensasi' => ['Format Dispensasi.docx', 'SURAT DISPENSASI'],
            'surat-edaran' => ['Format Edaran.docx', 'Perihal'],
            'surat-keterangan-siswa' => ['Format Keterangan Siswa.docx', 'SURAT KETERANGAN'],
            'surat-permohonan' => ['Format Permohonan.docx', 'Demikian permohonan ini kami sampaikan'],
            'surat-perjalanan-dinas' => ['Format SPPD.docx', 'SURAT PERJALANAN DINAS (SPD)'],
            'surat-izin' => ['Format Surat Izin.docx', 'MEMBERIKAN IZIN'],
            'surat-keterangan-bekerja' => ['Format Surat Keterangan Bekerja.docx', 'SURAT KETERANGAN BEKERJA'],
            'surat-perintah' => ['Format Surat Perintah.docx', 'MEMERINTAHKAN'],
            'surat-undangan' => ['Format Undangan.docx', 'Demikian surat  undangan ini kami sampaikan'],
        ];
        $templates = app(OutgoingLetterMasterTemplateService::class);
        $wordDocuments = app(OutgoingLetterWordDocumentService::class);

        foreach ($masters as $key => [$filename, $expectedText]) {
            $path = $templates->pathForKey($key);
            $this->assertIsString($path);
            $this->assertStringEndsWith($filename, $path);
            $this->assertFileExists($path);

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $this->assertIsString($zip->getFromName('word/document.xml'));
            $zip->close();
            $source = file_get_contents($path);
            $this->assertIsString($source);
            $this->assertSame($source, $templates->documentForKey($key));

            $letter = new OutgoingLetter(['content' => '<p>Isi ekspor disesuaikan.</p>']);
            $letter->forceFill(['template_key' => $key]);
            $generated = $wordDocuments->generate($letter);
            $this->assertNotSame($source, $generated);
            $this->assertSame($filename, $wordDocuments->filename($letter));
            $generatedPath = tempnam(sys_get_temp_dir(), 'sevars-generated-master-');
            $this->assertNotFalse($generatedPath);
            file_put_contents($generatedPath, $generated);
            try {
                $generatedZip = new ZipArchive;
                $this->assertTrue($generatedZip->open($generatedPath));
                $this->assertStringContainsString('Isi ekspor disesuaikan.', (string) $generatedZip->getFromName('word/document.xml'));
                $generatedZip->close();
            } finally {
                unlink($generatedPath);
            }

            $html = (string) $templates->htmlForKey($key);
            $visibleText = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertStringContainsString($expectedText, $visibleText);
            $this->assertNoLeadingBlankParagraph($html);
            $this->assertDoesNotMatchRegularExpression(
                '/<p\b[^>]*>(?:\s|\x{00A0}|&nbsp;|<br\b[^>]*\/?>)*<\/p>\s*$/iu',
                $html
            );
        }

        $sppdHtml = (string) $templates->htmlForKey('surat-perjalanan-dinas');
        $this->assertStringContainsString('<table', strtolower($sppdHtml));
        $sppdVisibleText = html_entity_decode(strip_tags($sppdHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('PEMERINTAH DAERAH PROVINSI JAWA BARAT', $sppdVisibleText);
        $this->assertStringContainsString('DADAN HERMAWAN', $sppdVisibleText);
        $this->assertSame(3, preg_match_all('/<table\b/i', $sppdHtml));
        $this->assertSame(19, preg_match_all('/<tr\b/i', $sppdHtml));
        preg_match_all('/<table\b[^>]*>.*?<\/table>/s', $sppdHtml, $sppdTables);
        $this->assertCount(3, $sppdTables[0]);
        $this->assertStringContainsString(
            'width:150.019mm;table-layout:fixed;border-collapse:collapse',
            $sppdTables[0][1]
        );
        $this->assertStringContainsString('width:5.009mm', $sppdTables[0][1]);
        $this->assertStringContainsString('width:72.513mm', $sppdTables[0][1]);
        $this->assertStringContainsString('width:72.496mm', $sppdTables[0][1]);
        $this->assertStringContainsString(
            'width:155.469mm;table-layout:fixed;border-collapse:collapse',
            $sppdTables[0][2]
        );
        $this->assertGreaterThanOrEqual(
            8,
            preg_match_all('/width:77\.735mm/', $sppdTables[0][2])
        );
        $this->assertStringContainsString('<img src="data:image/jpeg;base64,', $sppdHtml);
        $this->assertStringContainsString('width:21.112mm;height:28.699mm', $sppdHtml);
        $this->assertStringContainsString('border-top:1px solid #000', strtolower($sppdHtml));
        $this->assertStringContainsString('border-bottom:2px solid #000', strtolower($sppdHtml));
        $this->assertStringContainsString('width:23.037mm;height:31.012mm', $templates->headerHtmlForKey('surat-dispensasi'));
        $sppdLetterhead = substr($sppdHtml, 0, (int) strpos($sppdHtml, '</table>'));
        $this->assertStringContainsString('border:0', strtolower($sppdLetterhead));
        $this->assertStringContainsString(
            'min-width:15rem;white-space:nowrap;width:72.496mm',
            strtolower($sppdHtml)
        );
        $this->assertGreaterThanOrEqual(7, preg_match_all('/<p\b/i', $sppdLetterhead));
        $this->assertLessThan(
            strpos($sppdLetterhead, 'DINAS PENDIDIKAN'),
            strpos($sppdLetterhead, 'PEMERINTAH DAERAH PROVINSI JAWA BARAT')
        );

        $izinHtml = (string) $templates->htmlForKey('surat-izin');
        $this->assertMatchesRegularExpression('/>Dasar<\/span>\t{3}<span\b[^>]*>:/u', $izinHtml);

        foreach ([
            'surat-dispensasi' => [2, 5],
            'surat-perintah' => [2, 4],
        ] as $key => [$tableCount, $rowCount]) {
            $html = (string) $templates->htmlForKey($key);
            $this->assertSame($tableCount, preg_match_all('/<table\b/i', $html));
            $this->assertSame($rowCount, preg_match_all('/<tr\b/i', $html));
        }

        $izinHtml = (string) $templates->htmlForKey('surat-izin');
        $izinText = html_entity_decode(strip_tags($izinHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertSame(1, preg_match_all('/\bSURAT\s+IZIN\b/u', $izinText));
        $this->assertSame(1, substr_count($izinText, 'MEMBERIKAN IZIN'));
        $this->assertStringNotContainsString('MEMERINTAHKAN', $izinText);
        $this->assertStringContainsString('DADAN HERMAWAN, S.Pd., M.T', $izinText);
        $this->assertStringContainsString('NIP. 197701142014101003', $izinText);

        foreach (['individu', 'tabel'] as $variant) {
            $dispensasiHtml = (string) $templates->htmlForTemplate(
                'surat-dispensasi',
                null,
                $variant
            );
            $dispensasiText = html_entity_decode(
                strip_tags($dispensasiHtml),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
            $this->assertNoLeadingBlankParagraph($dispensasiHtml);
            $this->assertStringContainsString('HATA, S.Kom', $dispensasiText);
            $this->assertStringContainsString('Ub. Koordinator Tata Usaha', $dispensasiText);

            if ($variant === 'tabel') {
                $this->assertMatchesRegularExpression(
                    '/NO\..*?NIS.*?NAMA.*?KELAS/is',
                    strip_tags($dispensasiHtml)
                );
            } else {
                foreach (['Nama', 'Kelas', 'NIS', 'Asal Sekolah'] as $label) {
                    $this->assertStringContainsString($label, $dispensasiText);
                }
            }
        }

        foreach (['individu', 'tabel'] as $variant) {
            $perintahHtml = (string) $templates->htmlForTemplate(
                'surat-perintah',
                null,
                $variant
            );
            $perintahText = html_entity_decode(
                strip_tags($perintahHtml),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
            $this->assertNoLeadingBlankParagraph($perintahHtml);
            $this->assertSame(1, substr_count($perintahText, 'MEMERINTAHKAN'));
            $this->assertDoesNotMatchRegularExpression('/M\s+E\s+M\s+E\s+R\s+I\s+N/u', $perintahText);
        }

        $letterFields = (string) $templates->htmlForKey('surat-undangan');
        $this->assertStringContainsString('border:0', strtolower($letterFields));
        $this->assertStringContainsString('Nomor', $letterFields);
        $this->assertStringContainsString('Lampiran', $letterFields);
        $this->assertStringContainsString('Perihal', $letterFields);
        foreach (['surat-edaran', 'surat-permohonan', 'surat-undangan'] as $key) {
            $html = (string) $templates->htmlForKey($key);
            $this->assertDoesNotMatchRegularExpression(
                '/<\/table>\s*<p\b[^>]*>(?:\s|\x{00A0}|&nbsp;|<br\b[^>]*\/?>)*<\/p>/iu',
                $html
            );
        }
        $this->assertDoesNotMatchRegularExpression(
            '/<\/table>\s*<p\b[^>]*>(?:\s|\x{00A0}|&nbsp;|<br\b[^>]*\/?>)*<\/p>/iu',
            $sppdHtml
        );

        $fieldLetter = new OutgoingLetter(['content' => $letterFields]);
        $fieldLetter->forceFill(['template_key' => 'surat-undangan']);
        $fieldDocument = $wordDocuments->generate($fieldLetter);
        $fieldPath = tempnam(sys_get_temp_dir(), 'sevars-letter-fields-');
        $this->assertNotFalse($fieldPath);
        file_put_contents($fieldPath, $fieldDocument);
        try {
            $fieldZip = new ZipArchive;
            $this->assertTrue($fieldZip->open($fieldPath));
            $fieldXml = (string) $fieldZip->getFromName('word/document.xml');
            $fieldZip->close();
            $this->assertStringContainsString('Nomor', $fieldXml);
            $this->assertStringContainsString('Lampiran', $fieldXml);
            $this->assertStringContainsString('Perihal', $fieldXml);
            $this->assertGreaterThan(0, preg_match_all('/<w:tbl\b/i', $fieldXml));
        } finally {
            unlink($fieldPath);
        }

        $this->assertStringStartsWith(
            '<table',
            trim((string) $templates->htmlForKey('surat-edaran'))
        );
    }

    public function test_master_sppd_word_export_keeps_original_page_setup_and_applies_edits_and_signer(): void
    {
        $letter = new OutgoingLetter([
            'subject' => 'Perjalanan dinas',
            'content' => '<p>Isi yang diedit langsung.</p><table><tbody><tr><th>Tujuan</th></tr><tr><td>Cirebon</td></tr></tbody></table>',
            'issued_at' => now(),
        ]);
        $letter->forceFill(['template_key' => 'surat-perjalanan-dinas']);
        $letter->setRelation('signer', new User([
            'name' => 'SRI WAHYUNI',
            'position' => 'Kepala Sekolah',
            'nip' => '197001012000012001',
        ]));

        $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
        $path = tempnam(sys_get_temp_dir(), 'sevars-master-sppd-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = (string) $zip->getFromName('word/document.xml');
            $relationships = (string) $zip->getFromName('word/_rels/document.xml.rels');
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('Isi yang diedit langsung.', $xml);
        $this->assertStringContainsString('Cirebon', $xml);
        $this->assertStringContainsString('SRI WAHYUNI', $xml);
        $this->assertStringContainsString('w:w="18711" w:h="12191"', $xml);
        $this->assertStringContainsString('w:w="6000"', $xml);
        $this->assertStringContainsString('/image', $relationships);
    }

    public function test_sppd_master_letterhead_image_and_table_layout_survive_word_export(): void
    {
        $templates = app(OutgoingLetterMasterTemplateService::class);
        $letter = new OutgoingLetter([
            'subject' => 'Perjalanan dinas',
            'content' => (string) $templates->htmlForKey('surat-perjalanan-dinas'),
            'issued_at' => now(),
        ]);
        $letter->forceFill(['template_key' => 'surat-perjalanan-dinas']);

        $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
        $path = tempnam(sys_get_temp_dir(), 'sevars-sppd-letterhead-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = (string) $zip->getFromName('word/document.xml');
            $media = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (is_string($name) && str_starts_with($name, 'word/media/')) {
                    $media[] = $zip->getFromIndex($index);
                }
            }
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('PEMERINTAH DAERAH PROVINSI JAWA BARAT', $xml);
        $this->assertStringContainsString('DINAS PENDIDIKAN', $xml);
        $this->assertStringContainsString('DADAN HERMAWAN', $xml);
        $this->assertGreaterThanOrEqual(3, preg_match_all('/<w:tbl\b/', $xml));
        $firstTableEnd = strpos($xml, '</w:tbl>');
        $this->assertNotFalse($firstTableEnd);
        $headerTableXml = substr($xml, 0, $firstTableEnd);
        $this->assertStringContainsString('<w:top', $headerTableXml);
        $this->assertStringContainsString('<w:bottom', $headerTableXml);
        $this->assertNotEmpty($media);
        $this->assertContains(
            (string) base64_decode((string) preg_replace(
                '/^.*src="data:image\/jpeg;base64,([^"]+)".*$/s',
                '$1',
                (string) $templates->htmlForKey('surat-perjalanan-dinas')
            ), true),
            $media
        );
    }

    public function test_word_export_uses_official_letterhead_and_only_shows_yth_for_person_and_position(): void
    {
        $letter = new OutgoingLetter([
            'subject' => 'Undangan',
            'content' => 'Mohon kehadirannya.',
            'introductory_text' => 'Sehubungan dengan kegiatan sekolah.',
            'closing_text' => 'Demikian surat ini disampaikan.',
            'recipient_name' => 'Siti Aminah',
            'recipient_position' => 'Direktur',
            'recipient_institution' => 'PT Contoh',
            'recipient_address' => 'Jalan Merdeka 1',
        ]);
        $letter->forceFill([
            'letter_number' => '421/12/SMK11/X/2026',
            'issued_at' => '2026-10-29 10:00:00',
        ]);
        $letter->setRelation('signer', null);

        $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
        $path = tempnam(sys_get_temp_dir(), 'sevars-docx-test-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = (string) $zip->getFromName('word/document.xml');
            $header = (string) $zip->getFromName('word/header1.xml');
            $styles = (string) $zip->getFromName('word/styles.xml');
            $footer = (string) $zip->getFromName('word/footer1.xml');
            $settings = (string) $zip->getFromName('word/settings.xml');
            $hasSealImage = false;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (is_string($name) && str_starts_with($name, 'word/media/')) {
                    $hasSealImage = true;
                    break;
                }
            }
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('PEMERINTAH DAERAH PROVINSI JAWA BARAT', $header);
        $this->assertStringContainsString('Jl. Budi Cilember, Sukaraja, Cicendo, Bandung 40175', $header);
        $this->assertStringContainsString('smkn11bdg@gmail.com', $header);
        $this->assertStringContainsString('NSS: 341026003001', $header);
        $this->assertStringContainsString('Tidak ada', $xml);
        $this->assertStringNotContainsString('PEMERINTAH DAERAH PROVINSI JAWA BARAT', $xml);
        $this->assertStringContainsString('Yth. Siti Aminah', $xml);
        $this->assertStringContainsString('PT Contoh', $xml);
        $this->assertStringContainsString('Sehubungan dengan kegiatan sekolah.', $xml);
        $this->assertStringContainsString('Demikian surat ini disampaikan.', $xml);
        $expectedSections = [
            '29 Oktober 2026',
            'Nomor',
            'Lampiran',
            'Perihal',
            'Yth. Siti Aminah',
            'Sehubungan dengan kegiatan sekolah.',
            'Mohon kehadirannya.',
            'Demikian surat ini disampaikan.',
            'Hormat kami,',
        ];
        $orderedSections = array_map(
            static fn (string $text): int|false => strpos($xml, $text),
            $expectedSections
        );
        foreach ($orderedSections as $index => $position) {
            $this->assertNotFalse($position, "Dokumen Word tidak memuat bagian: {$expectedSections[$index]}.");
        }
        $sortedSections = $orderedSections;
        sort($sortedSections);
        $this->assertSame($sortedSections, $orderedSections);
        $this->assertStringContainsString('w:w="12189" w:h="18709"', $xml);
        $this->assertStringContainsString('w:top="3402"', $xml);
        $this->assertStringContainsString('w:right="1134"', $xml);
        $this->assertStringContainsString('w:bottom="1701"', $xml);
        $this->assertStringContainsString('w:left="1701"', $xml);
        $this->assertStringContainsString('Bookman Old Style', $styles);
        $this->assertStringContainsString('> IF </w:instrText>', $footer);
        $this->assertStringContainsString('> NUMPAGES </w:instrText>', $footer);
        $this->assertStringContainsString('<w:updateFields w:val="true"/>', $settings);
        $this->assertTrue($hasSealImage);
    }

    public function test_word_export_does_not_prefix_institution_only_with_yth(): void
    {
        $letter = new OutgoingLetter([
            'subject' => 'Undangan',
            'content' => 'Mohon kehadirannya.',
            'recipient_institution' => 'PT Akur Makmur',
        ]);
        $letter->forceFill([
            'letter_number' => '421/12/SMK11/X/2026',
            'issued_at' => now(),
        ]);
        $letter->setRelation('signer', null);

        $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
        $path = tempnam(sys_get_temp_dir(), 'sevars-docx-test-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('PT Akur Makmur', $xml);
        $this->assertStringNotContainsString('Yth.', $xml);
    }

    public function test_sppd_word_export_applies_placeholder_values_and_dynamic_signer(): void
    {
        $letter = new OutgoingLetter([
            'subject' => 'Perjalanan dinas',
            'content' => 'SPD yang diedit tidak boleh ditambahkan.',
            'issued_at' => now(),
        ]);
        $letter->forceFill([
            'template_key' => 'surat-perjalanan-dinas',
            'placeholder_values' => ['tempat_tujuan' => 'Cirebon'],
        ]);
        $letter->setRelation('signer', new User(['name' => 'PEJABAT DINAMIS']));

        $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
        $path = tempnam(sys_get_temp_dir(), 'sevars-sppd-edited-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('SPD yang diedit tidak boleh ditambahkan.', $xml);
        $this->assertStringContainsString('Cirebon', $xml);
        $this->assertStringContainsString('PEJABAT DINAMIS', $xml);
    }

    public function test_letter_text_formatter_removes_excessive_blank_lines(): void
    {
        $this->assertSame(
            "Pembuka\n\nIsi",
            OutgoingLetterTextFormatter::format(" \r\nPembuka\r\n\r\n\r\n\r\nIsi \n")
        );
    }

    public function test_word_export_embeds_canvas_signature_png(): void
    {
        $signature = (string) file_get_contents(public_path('logo_11.png'));
        $letter = new OutgoingLetter([
            'letter_number' => '421/12/SMK11/X/2026',
            'subject' => 'Surat bertanda tangan',
            'content' => 'Isi surat.',
            'issued_at' => now(),
        ]);
        $signer = new User(['name' => 'Kepala Sekolah']);
        $signer->forceFill([
            'signature_image_data' => 'data:image/png;base64,'.base64_encode($signature),
        ]);
        $letter->setRelation('signer', $signer);

        $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
        $path = tempnam(sys_get_temp_dir(), 'sevars-docx-signature-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $signatureImage = null;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (is_string($name) && str_starts_with($name, 'word/media/')) {
                    $image = $zip->getFromIndex($index);
                    if ($image === $signature) {
                        $signatureImage = $image;
                        break;
                    }
                }
            }
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertSame($signature, $signatureImage);
    }

    public function test_word_export_groups_signature_with_a_distinct_tte_verification_qr(): void
    {
        $letter = new OutgoingLetter([
            'letter_number' => '421/12/SMK11/X/2026',
            'subject' => 'Surat bertanda tangan',
            'content' => 'Isi surat.',
            'issued_at' => now(),
        ]);
        $signer = new User(['name' => 'Kepala Sekolah']);
        $signer->forceFill([
            'signature_image_data' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('logo_11.png'))),
        ]);
        $letter->setRelation('signer', $signer);
        $verification = new QrVerification;
        $verification->forceFill(['code' => 'SEVARS-TESTTTE01', 'is_active' => true]);
        $letter->setRelation('qrVerification', $verification);

        $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
        $path = tempnam(sys_get_temp_dir(), 'sevars-docx-tte-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = (string) $zip->getFromName('word/document.xml');
            $mediaCount = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (is_string($name) && str_starts_with($name, 'word/media/')) {
                    $mediaCount++;
                }
            }
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('Verifikasi TTE', $xml);
        $this->assertStringContainsString('SEVARS-TESTTTE01', $xml);
        $this->assertStringContainsString('w:gridSpan w:val="2"', $xml);
        $this->assertStringContainsString('w:val="nil"', $xml);
        $this->assertStringContainsString('Surat disahkan secara elektronik melalui SEVARS.', $xml);
        $this->assertGreaterThanOrEqual(3, $mediaCount);
    }

    public function test_word_export_embeds_pdf_docx_and_image_attachment_contents(): void
    {
        Storage::fake('local');
        $service = app(OutgoingLetterWordDocumentService::class);
        $sourceDocx = $service->generate(new OutgoingLetter([
            'letter_number' => '421/12/SMK11/X/2026',
            'subject' => 'Dokumen sumber',
            'content' => 'Isi sumber.',
            'issued_at' => now(),
        ]));
        $pdf = Pdf::loadHTML('<p>Isi PDF lampiran</p>')->setPaper('a4')->output();
        Storage::disk('local')->put('outgoing-letters/attachments/sumber.docx', $sourceDocx);
        Storage::disk('local')->put('outgoing-letters/attachments/sumber.pdf', $pdf);
        Storage::disk('local')->put('outgoing-letters/attachments/sumber.png', file_get_contents(public_path('logo_11.png')));

        $letter = new OutgoingLetter([
            'letter_number' => '421/12/SMK11/X/2026',
            'subject' => 'Dokumen lampiran',
            'content' => 'Isi utama.',
            'issued_at' => now(),
        ]);
        $letter->forceFill(['attachments' => [
            ['path' => 'outgoing-letters/attachments/sumber.pdf', 'name' => 'sumber.pdf'],
            ['path' => 'outgoing-letters/attachments/sumber.docx', 'name' => 'sumber.docx'],
            ['path' => 'outgoing-letters/attachments/sumber.png', 'name' => 'sumber.png'],
        ]]);
        $letter->setRelation('signer', null);

        $document = $service->generate($letter);
        $path = tempnam(sys_get_temp_dir(), 'sevars-docx-attachments-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $embeddedPdf = $zip->getFromName('word/embeddings/sevars-attachment-1.pdf');
            $embeddedParts = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (str_starts_with($name, 'word/embeddings/')) {
                    $embeddedParts[] = $name;
                }
            }
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
            unset($zip);
            $this->assertIsString($embeddedPdf);
            $this->assertStringStartsWith('%PDF-', $embeddedPdf);
            $this->assertContains('word/embeddings/sevars-attachment-1.pdf', $embeddedParts);
            $this->assertGreaterThan(1, count($embeddedParts));
            $this->assertStringContainsString('Buka lampiran PDF: sumber.pdf', html_entity_decode($xml));
            $this->assertStringContainsString('Lampiran: sumber.docx', $xml);
            $this->assertStringContainsString('Lampiran: sumber.png', $xml);
        } finally {
            unlink($path);
        }
    }

    private function assertNoLeadingBlankParagraph(string $html): void
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div>'.$html.'</div>',
                LIBXML_NONET | LIBXML_HTML_NODEFDTD
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        $container = $loaded ? $document->getElementsByTagName('div')->item(0) : null;
        $this->assertInstanceOf(\DOMElement::class, $container);
        foreach ($container->childNodes as $child) {
            if ($child instanceof \DOMText && trim(str_replace("\u{00A0}", ' ', $child->textContent)) === '') {
                continue;
            }

            $this->assertFalse(
                $child instanceof \DOMElement
                    && $child->localName === 'p'
                    && trim(str_replace("\u{00A0}", ' ', $child->textContent)) === '',
                'Rendered templates should not begin with a blank paragraph.'
            );

            return;
        }
    }
}
