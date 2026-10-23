<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Services\OutgoingLetterAttachmentService;
use App\Services\OutgoingLetterWordDocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Tests\TestCase;

class OutgoingLetterAttachmentTest extends TestCase
{
    public function test_pdf_merges_pdf_ready_word_and_image_attachments_after_the_letter(): void
    {
        Storage::fake('local');
        $wordPath = 'outgoing-letters/attachments/informasi.docx';
        $imagePath = 'outgoing-letters/attachments/logo.png';
        $wordLetter = new OutgoingLetter([
            'letter_number' => '421/12/SMK11/X/2026',
            'subject' => 'Lampiran',
            'content' => 'Isi lampiran.',
            'issued_at' => now(),
        ]);
        $wordLetter->setRelation('signer', null);
        Storage::disk('local')->put($wordPath, app(OutgoingLetterWordDocumentService::class)->generate($wordLetter));
        Storage::disk('local')->put($imagePath, file_get_contents(public_path('logo_11.png')));

        $basePdf = Pdf::loadHTML('<p>Surat utama</p>')->setPaper('a4')->output();
        $merged = app(OutgoingLetterAttachmentService::class)->appendToPdf($basePdf, [
            [
                'path' => $wordPath,
                'name' => 'informasi.docx',
                'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'size' => Storage::disk('local')->size($wordPath),
            ],
            [
                'path' => $imagePath,
                'name' => 'logo.png',
                'mime' => 'image/png',
                'size' => Storage::disk('local')->size($imagePath),
            ],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'sevars-merged-test-');
        $this->assertNotFalse($path);
        file_put_contents($path, $merged);

        try {
            $reader = new Fpdi;
            $pageCount = $reader->setSourceFile($path);
        } finally {
            unlink($path);
        }

        $this->assertSame(3, $pageCount);
    }
}
