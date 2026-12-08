<?php

namespace App\Services;

use App\Models\OutgoingLetter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class OutgoingLetterWordDocumentService
{
    public function __construct(
        private readonly OutgoingLetterMasterTemplateService $masterTemplates,
        private readonly OutgoingLetterTemplateProcessor $templateProcessor
    ) {}

    public function generate(OutgoingLetter $letter): string
    {
        $sourcePath = $this->sourcePath($letter);
        if ($sourcePath === null || ! is_file($sourcePath)) {
            throw new RuntimeException('File template Word asli untuk surat ini tidak ditemukan.');
        }

        $document = $this->templateProcessor->render($sourcePath, $letter);

        return empty($letter->attachments)
            ? $document
            : $this->appendAttachmentsToPackage($document, $letter);
    }

    public function filename(OutgoingLetter $letter): string
    {
        if (! empty($letter->letter_number)) {
            return 'surat-keluar-'.Str::slug($letter->letter_number).'.docx';
        }

        $letter->loadMissing('template');
        $metadata = $letter->template?->metadata ?? [];
        $templateKey = $this->masterTemplates->keyForTemplate(
            $letter->template_key ?? $metadata['official_template_key'] ?? null,
            $letter->template_source_path ?? $metadata['word_template_path'] ?? null,
        );

        if ($templateKey !== null) {
            return $this->masterTemplates->filenameForKey($templateKey)
                ?? 'master-surat-keluar.docx';
        }

        return 'surat-keluar-'.Str::slug($letter->registration_number ?: 'draft').'.docx';
    }

    private function sourcePath(OutgoingLetter $letter): ?string
    {
        if ($letter->template_source_path !== null) {
            return $this->masterTemplates->pathForTemplate(
                null,
                $letter->template_source_path,
            );
        }

        $letter->loadMissing('template');
        $metadata = $letter->template?->metadata ?? [];
        $storedPath = $this->masterTemplates->exportSourcePathForTemplate(
            $letter->template_key ?? $metadata['official_template_key'] ?? null,
            $metadata['word_template_path'] ?? null,
            $metadata['word_template_variant_paths'] ?? [],
            $letter->template_variant,
        );

        return $storedPath === null
            ? null
            : $this->masterTemplates->pathForTemplate(null, $storedPath);
    }

    /**
     * @return list<array{index: int, name: string, content: string}>
     */
    private function pdfAttachments(OutgoingLetter $letter): array
    {
        $attachments = [];
        foreach ($letter->attachments ?? [] as $index => $attachment) {
            $disk = Storage::disk('local');
            if (! $disk->exists($attachment['path'])) {
                throw new RuntimeException("Lampiran {$attachment['name']} tidak ditemukan.");
            }
            if (strtolower(pathinfo($attachment['name'], PATHINFO_EXTENSION)) === 'pdf') {
                $attachments[] = [
                    'index' => $index + 1,
                    'name' => $attachment['name'],
                    'content' => $disk->get($attachment['path']),
                ];
            }
        }

        return $attachments;
    }

    private function appendAttachmentsToPackage(string $rawDocx, OutgoingLetter $letter): string
    {
        $attachments = $this->pdfAttachments($letter);
        if ($attachments === []) {
            return $rawDocx;
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'sevars-raw-attach-');
        if ($temporaryPath === false) {
            throw new RuntimeException('Berkas sementara untuk lampiran Word tidak dapat dibuat.');
        }

        try {
            if (file_put_contents($temporaryPath, $rawDocx) === false) {
                throw new RuntimeException('Dokumen Word sementara untuk lampiran tidak dapat ditulis.');
            }

            $this->embedPdfAttachments($temporaryPath, $attachments);
            $merged = file_get_contents($temporaryPath);
            if ($merged === false) {
                throw new RuntimeException('Dokumen Word dengan lampiran tidak dapat dibaca.');
            }

            return $merged;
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
}
