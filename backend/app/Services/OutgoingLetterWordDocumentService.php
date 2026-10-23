<?php

namespace App\Services;

use App\Models\OutgoingLetter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use RuntimeException;
use ZipArchive;

class OutgoingLetterWordDocumentService
{
    public function generate(OutgoingLetter $letter): string
    {
        $letter->loadMissing('signer');

        $word = new PhpWord;
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(11);
        $logoPath = public_path('logo_11.png');
        if (! is_file($logoPath)) {
            throw new RuntimeException('Logo resmi SMKN 11 Bandung tidak ditemukan.');
        }
        $section = $word->addSection([
            'marginTop' => 850,
            'marginBottom' => 850,
            'marginLeft' => 1100,
            'marginRight' => 850,
        ]);

        $header = $section->addHeader();
        $table = $header->addTable(['alignment' => 'center', 'borderSize' => 0, 'cellMargin' => 0]);
        $table->addRow();
        $table->addCell(1500)->addImage($logoPath, [
            'width' => 66,
            'height' => 78,
            'alignment' => Jc::CENTER,
        ]);
        $school = $table->addCell(8200);
        foreach ([
            'PEMERINTAH DAERAH PROVINSI JAWA BARAT',
            'DINAS PENDIDIKAN',
            'CABANG DINAS PENDIDIKAN WILAYAH VII',
            'SMK NEGERI 11 BANDUNG',
            'Bisnis dan Manajemen - Teknologi Informasi - Seni dan Ekonomi Kreatif',
            'Jl. Budi Cilember – Cicendo – Sukaraja, Bandung 4017',
            'smkn11bdg.sch.id  |  official@smkn11bdg.sch.id  |  NPSN: 20219175  |  NSS: 34.1.02.60.03.00',
        ] as $index => $line) {
            $school->addText($line, [
                'bold' => $index < 4,
                'size' => $index === 3 ? 15 : ($index < 4 ? 11 : 8),
            ], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        }
        $section->addText(str_repeat('_', 100), ['size' => 8], ['spaceAfter' => 10]);
        $alignment = $letter->recipient_alignment === 'right' ? Jc::END : Jc::START;
        if ($letter->recipient_name && $letter->recipient_position) {
            $section->addText('Yth. '.$letter->recipient_name, [], ['alignment' => $alignment]);
            $section->addText($letter->recipient_position, [], ['alignment' => $alignment]);
        }
        if ($letter->recipient_institution) {
            $section->addText($letter->recipient_institution, [], ['alignment' => $alignment]);
        }
        if ($letter->recipient_address) {
            foreach (preg_split('/\R/', $letter->recipient_address) ?: [] as $line) {
                $section->addText($line, [], ['alignment' => $alignment]);
            }
        }
        if ($letter->recipient_name || $letter->recipient_position || $letter->recipient_institution || $letter->recipient_address) {
            $section->addTextBreak(1);
        }

        $meta = $section->addTable(['borderSize' => 0, 'cellMargin' => 0]);
        foreach ([
            'Nomor' => $letter->letter_number,
            'Lampiran' => $letter->attachment_note ?: '-',
            'Perihal' => $letter->subject,
        ] as $label => $value) {
            $meta->addRow();
            $meta->addCell(1600)->addText($label);
            $meta->addCell(6800)->addText(': '.(string) $value);
        }
        $section->addTextBreak(1);
        if ($letter->introductory_text) {
            foreach (preg_split('/\R/', $letter->introductory_text) ?: [] as $line) {
                $section->addText($line === '' ? ' ' : $line, [], ['spaceAfter' => 2]);
            }
            $section->addTextBreak(1);
        }
        foreach (preg_split('/\R/', $letter->content) ?: [] as $line) {
            $section->addText($line === '' ? ' ' : $line, [], ['spaceAfter' => 2]);
        }
        if ($letter->closing_text) {
            $section->addTextBreak(1);
            foreach (preg_split('/\R/', $letter->closing_text) ?: [] as $line) {
                $section->addText($line === '' ? ' ' : $line, [], ['spaceAfter' => 2]);
            }
        }

        $section->addTextBreak(2);
        $section->addText(
            Carbon::parse($letter->issued_at)->locale('id')->translatedFormat('d F Y'),
            [],
            ['alignment' => Jc::END, 'spaceAfter' => 8]
        );
        $section->addText('Hormat kami,', [], ['alignment' => Jc::CENTER]);
        $section->addText($letter->signer?->position ?: 'Kepala Sekolah', [], ['alignment' => Jc::CENTER]);
        if ($letter->signer?->signature_image_path) {
            $signatureDisk = Storage::disk('public');
            $signaturePath = $letter->signer->signature_image_path;
            if (! $signatureDisk->exists($signaturePath)) {
                throw new RuntimeException('Berkas tanda tangan Kepala Sekolah tidak ditemukan.');
            }
            $section->addImage($signatureDisk->path($signaturePath), [
                'width' => 150,
                'height' => 72,
                'alignment' => Jc::CENTER,
            ]);
        } else {
            $section->addTextBreak(4);
        }
        $section->addText($letter->signer?->name ?: 'Kepala Sekolah', ['bold' => true, 'underline' => 'single'], ['alignment' => Jc::CENTER]);
        $pdfAttachments = [];
        foreach ($letter->attachments ?? [] as $index => $attachment) {
            $disk = Storage::disk('local');
            if (! $disk->exists($attachment['path'])) {
                throw new RuntimeException("Lampiran {$attachment['name']} tidak ditemukan.");
            }
            $source = $disk->path($attachment['path']);
            $extension = strtolower(pathinfo($attachment['name'], PATHINFO_EXTENSION));

            $section->addPageBreak();
            $section->addText('Lampiran: '.$attachment['name'], ['bold' => true, 'size' => 12]);
            if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                $section->addImage($source, [
                    'width' => 500,
                    'height' => 650,
                    'wrappingStyle' => 'inline',
                ]);
            } elseif ($extension === 'docx') {
                $section->addText('Dokumen Word disematkan; buka objek berikut untuk melihat isinya.');
                $section->addOLEObject($source, ['width' => 360, 'height' => 80]);
            } elseif ($extension === 'pdf') {
                $section->addText('PDF disematkan di dalam dokumen Word. Klik tautan untuk membuka lampiran.');
                $pdfAttachments[] = [
                    'index' => $index + 1,
                    'name' => $attachment['name'],
                    'content' => $disk->get($attachment['path']),
                ];
            } else {
                throw new RuntimeException("Jenis lampiran {$attachment['name']} belum didukung.");
            }
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'sevars-word-');
        if ($temporaryPath === false) {
            throw new RuntimeException('Berkas sementara untuk ekspor Word tidak dapat dibuat.');
        }
        try {
            IOFactory::createWriter($word, 'Word2007')->save($temporaryPath);
            $content = file_get_contents($temporaryPath);
            if ($content === false) {
                throw new RuntimeException('Dokumen Word hasil ekspor tidak dapat dibaca.');
            }

            if ($pdfAttachments !== []) {
                $this->embedPdfAttachments($temporaryPath, $pdfAttachments);
                $content = file_get_contents($temporaryPath);
                if ($content === false) {
                    throw new RuntimeException('Dokumen Word dengan lampiran PDF tidak dapat dibaca.');
                }
            }

            return $content;
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    /**
     * @param  list<array{index: int, name: string, content: string}>  $attachments
     */
    private function embedPdfAttachments(string $docxPath, array $attachments): void
    {
        $zip = new ZipArchive;
        if ($zip->open($docxPath) !== true) {
            throw new RuntimeException('Dokumen Word tidak dapat dibuka untuk menyematkan PDF.');
        }

        try {
            $relationships = $zip->getFromName('word/_rels/document.xml.rels');
            $document = $zip->getFromName('word/document.xml');
            $contentTypes = $zip->getFromName('[Content_Types].xml');
            if ($relationships === false || $document === false || $contentTypes === false) {
                throw new RuntimeException('Struktur dokumen Word tidak lengkap untuk menyematkan PDF.');
            }

            preg_match_all('/Id="rId(\d+)"/', $relationships, $ids);
            $nextId = empty($ids[1]) ? 1 : max(array_map('intval', $ids[1])) + 1;
            $links = '';
            foreach ($attachments as $attachment) {
                $partName = 'sevars-attachment-'.$attachment['index'].'.pdf';
                $target = 'embeddings/'.$partName;
                $relationshipId = 'rId'.$nextId++;
                if (! $zip->addFromString('word/'.$target, $attachment['content'])) {
                    throw new RuntimeException("Lampiran {$attachment['name']} tidak dapat disematkan ke Word.");
                }

                $relationships = str_replace(
                    '</Relationships>',
                    '<Relationship Id="'.$relationshipId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="'.$target.'"/></Relationships>',
                    $relationships,
                );
                $label = htmlspecialchars('Buka lampiran PDF: '.$attachment['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $links .= '<w:p><w:hyperlink r:id="'.$relationshipId.'"><w:r><w:rPr><w:color w:val="0563C1"/><w:u w:val="single"/></w:rPr><w:t>'.$label.'</w:t></w:r></w:hyperlink></w:p>';

                if (! preg_match('/<Default\b[^>]*Extension="pdf"/i', $contentTypes)) {
                    $contentTypes = str_replace(
                        '</Types>',
                        '<Default Extension="pdf" ContentType="application/pdf"/></Types>',
                        $contentTypes,
                    );
                }
            }

            $document = str_replace('</w:body>', $links.'</w:body>', $document);
            $zip->addFromString('word/_rels/document.xml.rels', $relationships);
            $zip->addFromString('word/document.xml', $document);
            $zip->addFromString('[Content_Types].xml', $contentTypes);
        } finally {
            $zip->close();
        }
    }

    public function filename(OutgoingLetter $letter): string
    {
        return 'surat-keluar-'.Str::slug($letter->letter_number ?: $letter->registration_number).'.docx';
    }
}
