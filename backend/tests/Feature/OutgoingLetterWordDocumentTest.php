<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Services\OutgoingLetterMasterTemplateService;
use App\Services\OutgoingLetterTextFormatter;
use App\Services\OutgoingLetterWordDocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class OutgoingLetterWordDocumentTest extends TestCase
{
    private function sourceDocx(string $text, string $prefix = 'raw-source-'): string
    {
        $word = new PhpWord;
        $word->addSection()->addText($text);
        $path = tempnam(sys_get_temp_dir(), $prefix);
        if ($path === false) {
            throw new RuntimeException('Temporary DOCX could not be created.');
        }
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return $path;
    }

    public function test_uploaded_template_export_replaces_placeholders_without_changing_layout_parts(): void
    {
        Storage::fake('local');
        $word = new PhpWord;
        $section = $word->addSection([
            'pageSizeW' => 11906,
            'pageSizeH' => 16838,
            'marginTop' => 1200,
            'marginBottom' => 1400,
            'marginLeft' => 1500,
            'marginRight' => 1500,
        ]);
        $section->addHeader()->addText('Original letterhead');
        $section->addFooter()->addText('Original footer');
        $section->addText('Number: ${letter_number}');
        $section->addText('Recipient: ${recipient_name}');
        $section->addText('Subject: ${subject}');
        $section->addText('Date: ${date}');
        $table = $section->addTable(['borderSize' => 0]);
        $table->addRow();
        $table->addCell(4000)->addText('Custom: ${custom_value}');
        $sourcePath = $this->sourceDocx('unused');
        IOFactory::createWriter($word, 'Word2007')->save($sourcePath);
        $source = file_get_contents($sourcePath);
        $this->assertIsString($source);
        $storedPath = 'templates/uploads/source-template.docx';
        Storage::disk('local')->put($storedPath, $source);

        $letter = new OutgoingLetter([
            'subject' => 'Undangan rapat',
            'recipient_name' => 'Dinas Pendidikan',
            'placeholder_values' => [
                'letter_date' => '2026-04-15',
                'custom_value' => 'Ruang rapat',
            ],
        ]);
        $letter->forceFill([
            'letter_number' => 'B/001/SMKN11BDG/VI/2026',
            'template_source_path' => $storedPath,
            'placeholder_values' => [
                'letter_date' => '2026-04-15',
                'custom_value' => 'Ruang rapat',
            ],
        ]);
        $generated = app(OutgoingLetterWordDocumentService::class)->generate($letter);
        $outputPath = tempnam(sys_get_temp_dir(), 'raw-template-output-');
        $this->assertNotFalse($outputPath);
        file_put_contents($outputPath, $generated);
        $sourceZip = new ZipArchive;
        $outputZip = new ZipArchive;
        try {
            $this->assertTrue($sourceZip->open($sourcePath));
            $this->assertTrue($outputZip->open($outputPath));
            $sourceXml = (string) $sourceZip->getFromName('word/document.xml');
            $outputXml = (string) $outputZip->getFromName('word/document.xml');
            $this->assertStringContainsString('B/001/SMKN11BDG/VI/2026', $outputXml);
            $this->assertStringContainsString('Dinas Pendidikan', $outputXml);
            $this->assertStringContainsString('Undangan rapat', $outputXml);
            $this->assertStringContainsString('Ruang rapat', $outputXml);
            $this->assertStringContainsString('15 April 2026', $outputXml);
            $this->assertStringNotContainsString('${', $outputXml);
            $this->assertSame(
                $sourceZip->getFromName('word/header1.xml'),
                $outputZip->getFromName('word/header1.xml')
            );
            $this->assertSame(
                $sourceZip->getFromName('word/footer1.xml'),
                $outputZip->getFromName('word/footer1.xml')
            );
            $this->assertSame($this->sectionProperties($sourceXml), $this->sectionProperties($outputXml));
            $this->assertSame($source, Storage::disk('local')->get($storedPath));
        } finally {
            $sourceZip->close();
            $outputZip->close();
            unlink($sourcePath);
            unlink($outputPath);
        }
    }

    public function test_official_docx_masters_round_trip_without_added_content(): void
    {
        $templates = app(OutgoingLetterMasterTemplateService::class);
        $documents = app(OutgoingLetterWordDocumentService::class);
        foreach ([
            'surat-dispensasi',
            'surat-edaran',
            'surat-keterangan-siswa',
            'surat-permohonan',
            'surat-perjalanan-dinas',
            'surat-izin',
            'surat-keterangan-bekerja',
            'surat-perintah',
            'surat-undangan',
        ] as $key) {
            $sourcePath = $templates->pathForKey($key);
            $this->assertIsString($sourcePath);
            $source = file_get_contents($sourcePath);
            $this->assertIsString($source);
            $letter = new OutgoingLetter;
            $letter->forceFill([
                'template_key' => $key,
                'template_source_path' => 'templates/word/'.basename($sourcePath),
            ]);

            $this->assertSame($source, $documents->generate($letter), "Unexpected changes to {$key}.");
        }
    }

    public function test_snapshotted_source_path_takes_precedence_over_official_template_key(): void
    {
        Storage::fake('local');
        $sourcePath = $this->sourceDocx('Snapshot marker: ${subject}');
        $storedPath = 'templates/uploads/snapshot.docx';
        Storage::disk('local')->put($storedPath, file_get_contents($sourcePath));
        $letter = new OutgoingLetter(['subject' => 'Original template version']);
        $letter->forceFill([
            'template_key' => 'surat-edaran',
            'template_source_path' => $storedPath,
        ]);

        try {
            $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
            $this->assertStringContainsString(
                'Snapshot marker: Original template version',
                $this->documentXml($document)
            );
        } finally {
            unlink($sourcePath);
        }
    }

    public function test_docx_export_requires_an_original_template(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('File template Word asli untuk surat ini tidak ditemukan.');

        app(OutgoingLetterWordDocumentService::class)->generate(new OutgoingLetter);
    }

    public function test_word_export_embeds_pdf_attachment_without_regenerating_the_template(): void
    {
        Storage::fake('local');
        $sourcePath = $this->sourceDocx('Original document content.');
        $storedPath = 'templates/uploads/attachments-source.docx';
        $source = file_get_contents($sourcePath);
        Storage::disk('local')->put($storedPath, $source);
        Storage::disk('local')->put(
            'outgoing-letters/attachments/source.pdf',
            Pdf::loadHTML('<p>PDF attachment content</p>')->setPaper('a4')->output()
        );
        $letter = new OutgoingLetter;
        $letter->forceFill([
            'template_source_path' => $storedPath,
            'attachments' => [
                ['path' => 'outgoing-letters/attachments/source.pdf', 'name' => 'source.pdf'],
            ],
        ]);

        try {
            $document = app(OutgoingLetterWordDocumentService::class)->generate($letter);
            $path = tempnam(sys_get_temp_dir(), 'docx-attachment-');
            $this->assertNotFalse($path);
            file_put_contents($path, $document);
            $zip = new ZipArchive;
            try {
                $this->assertTrue($zip->open($path));
                $this->assertNotFalse($zip->getFromName('word/embeddings/sevars-attachment-1.pdf'));
                $this->assertStringContainsString(
                    'Original document content.',
                    (string) $zip->getFromName('word/document.xml')
                );
            } finally {
                $zip->close();
                unlink($path);
            }
        } finally {
            unlink($sourcePath);
        }
    }

    public function test_letter_text_formatter_removes_excessive_blank_lines(): void
    {
        $this->assertSame(
            "Pembuka\n\nIsi",
            OutgoingLetterTextFormatter::format(" \r\nPembuka\r\n\r\n\r\n\r\nIsi \n")
        );
    }

    private function documentXml(string $document): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx-xml-');
        $this->assertNotFalse($path);
        file_put_contents($path, $document);
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($path));

            return (string) $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
            unlink($path);
        }
    }

    private function sectionProperties(string $xml): string
    {
        $this->assertSame(1, preg_match('/<w:sectPr\b.*?<\/w:sectPr>/s', $xml, $matches));

        return $matches[0];
    }
}
