<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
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
            'issued_at' => now(),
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
            $xml = (string) $zip->getFromName('word/header1.xml')
                .(string) $zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('PEMERINTAH DAERAH PROVINSI JAWA BARAT', $xml);
        $this->assertStringContainsString('Yth. Siti Aminah', $xml);
        $this->assertStringContainsString('PT Contoh', $xml);
        $this->assertStringContainsString('Sehubungan dengan kegiatan sekolah.', $xml);
        $this->assertStringContainsString('Demikian surat ini disampaikan.', $xml);
        $this->assertStringNotContainsString('Bandung,', $xml);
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
            $xml = (string) $zip->getFromName('word/header1.xml')
                .(string) $zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('PT Akur Makmur', $xml);
        $this->assertStringNotContainsString('Yth.', $xml);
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
