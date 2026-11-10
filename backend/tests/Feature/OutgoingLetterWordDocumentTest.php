<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Models\QrVerification;
use App\Models\User;
use App\Services\OutgoingLetterTextFormatter;
use App\Services\OutgoingLetterWordDocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class OutgoingLetterWordDocumentTest extends TestCase
{
    public function test_word_export_uses_official_letterhead_and_only_shows_yth_for_person_and_position(): void
    {
        $letter = new OutgoingLetter([
            'letter_number' => '421/12/SMK11/X/2026',
            'subject' => 'Undangan',
            'content' => 'Mohon kehadirannya.',
            'introductory_text' => 'Sehubungan dengan kegiatan sekolah.',
            'closing_text' => 'Demikian surat ini disampaikan.',
            'issued_at' => '2026-10-29 10:00:00',
            'recipient_name' => 'Siti Aminah',
            'recipient_position' => 'Direktur',
            'recipient_institution' => 'PT Contoh',
            'recipient_address' => 'Jalan Merdeka 1',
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
        $this->assertStringContainsString('Jl. Budi Cilember – Cicendo – Sukaraja Bandung 4017', $header);
        $this->assertStringContainsString('http://smkn11bdg.sch.id', $header);
        $this->assertStringContainsString('official@smkn11bdg.sch.id', $header);
        $this->assertStringNotContainsString('PEMERINTAH DAERAH PROVINSI JAWA BARAT', $xml);
        $this->assertStringContainsString('Yth. Siti Aminah', $xml);
        $this->assertStringContainsString('PT Contoh', $xml);
        $this->assertStringContainsString('Sehubungan dengan kegiatan sekolah.', $xml);
        $this->assertStringContainsString('Demikian surat ini disampaikan.', $xml);
        $orderedSections = array_map(
            static fn (string $text): int|false => strpos($xml, $text),
            ['29 Oktober 2026', 'Nomor', 'Lampiran', 'Perihal', 'Yth. Siti Aminah', 'Sehubungan dengan kegiatan sekolah.', 'Mohon kehadirannya.', 'Demikian surat ini disampaikan.', 'Hormat kami,']
        );
        $this->assertNotContains(false, $orderedSections);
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
            'letter_number' => '421/12/SMK11/X/2026',
            'subject' => 'Undangan',
            'content' => 'Mohon kehadirannya.',
            'issued_at' => now(),
            'recipient_institution' => 'PT Akur Makmur',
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
}
