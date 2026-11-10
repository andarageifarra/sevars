<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use RuntimeException;
use setasign\Fpdi\Fpdi;

class OutgoingLetterAttachmentService
{
    /**
     * @param  list<array{path: string, name: string, mime: string, size: int}>  $attachments
     */
    public function appendToPdf(string $pdf, array $attachments): string
    {
        if ($attachments === []) {
            return $pdf;
        }

        $disk = Storage::disk('local');
        $temporaryFiles = [];
        $basePath = tempnam(sys_get_temp_dir(), 'sevars-letter-');
        if ($basePath === false) {
            throw new RuntimeException('Berkas sementara untuk PDF tidak dapat dibuat.');
        }
        $temporaryFiles[] = $basePath;

        try {
            file_put_contents($basePath, $pdf);
            $attachmentPaths = [];
            foreach ($attachments as $attachment) {
                $source = $disk->path($attachment['path']);
                if (! $disk->exists($attachment['path'])) {
                    throw new RuntimeException("Lampiran {$attachment['name']} tidak ditemukan.");
                }

                $extension = strtolower(pathinfo($attachment['name'], PATHINFO_EXTENSION));
                $attachmentPaper = 'a4';
                if ($extension === 'pdf') {
                    $attachmentPaths[] = $source;

                    continue;
                }

                $attachmentPdfPath = tempnam(sys_get_temp_dir(), 'sevars-attachment-');
                if ($attachmentPdfPath === false) {
                    throw new RuntimeException('Berkas sementara untuk konversi lampiran tidak dapat dibuat.');
                }
                $temporaryFiles[] = $attachmentPdfPath;

                if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                    $image = base64_encode((string) file_get_contents($source));
                    $mime = $extension === 'png' ? 'image/png' : 'image/jpeg';
                    $html = '<html><body style="margin:0"><img style="width:100%;height:100%;object-fit:contain" src="data:'.$mime.';base64,'.$image.'"></body></html>';
                } elseif ($extension === 'docx') {
                    $word = IOFactory::load($source);
                    $htmlPath = tempnam(sys_get_temp_dir(), 'sevars-word-');
                    if ($htmlPath === false) {
                        throw new RuntimeException('Berkas sementara untuk konversi Word tidak dapat dibuat.');
                    }
                    $temporaryFiles[] = $htmlPath;
                    IOFactory::createWriter($word, 'HTML')->save($htmlPath);
                    $html = (string) file_get_contents($htmlPath);
                    $attachmentPaper = [0, 0, 609.4488, 935.4331];
                } else {
                    throw new RuntimeException("Jenis lampiran {$attachment['name']} belum didukung.");
                }

                $convertedPdf = Pdf::loadHTML($html)->setPaper($attachmentPaper)->output();
                file_put_contents($attachmentPdfPath, $convertedPdf);
                $attachmentPaths[] = $attachmentPdfPath;
            }

            $merged = new Fpdi;
            foreach ([$basePath, ...$attachmentPaths] as $sourcePath) {
                $pageCount = $merged->setSourceFile($sourcePath);
                for ($page = 1; $page <= $pageCount; $page++) {
                    $template = $merged->importPage($page);
                    $size = $merged->getTemplateSize($template);
                    $merged->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $merged->useTemplate($template);
                }
            }

            return $merged->Output('S');
        } finally {
            foreach ($temporaryFiles as $temporaryFile) {
                if (is_file($temporaryFile)) {
                    unlink($temporaryFile);
                }
            }
        }
    }
}
