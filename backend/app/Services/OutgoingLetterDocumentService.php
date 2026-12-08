<?php

namespace App\Services;

use App\Models\OutgoingLetter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class OutgoingLetterDocumentService
{
    public function __construct(
        private readonly OutgoingLetterAttachmentService $attachments,
        private readonly OutgoingLetterMasterTemplateService $masterTemplates,
    ) {}

    public function ensureStored(OutgoingLetter $letter): string
    {
        $path = $this->path($letter);
        $disk = Storage::disk('local');

        if ($disk->exists($path) && ($letter->updated_at === null || $disk->lastModified($path) >= $letter->updated_at->getTimestamp())) {
            return $path;
        }

        $letter->loadMissing(['qrVerification', 'signer', 'template']);
        $isSppd = $letter->template_key === 'surat-perjalanan-dinas';
        if ($isSppd && $letter->signer === null) {
            throw new RuntimeException('Data pejabat penandatangan SPPD tidak ditemukan.');
        }
        $qr = $letter->qrVerification;

        if ($qr === null || ! $qr->is_active || $letter->letter_number === null) {
            throw new RuntimeException('Surat belum memiliki nomor resmi dan QR verifikasi aktif.');
        }

        $letterheadSealPath = public_path('logo_pemprov_jabar.png');
        if (! is_file($letterheadSealPath)) {
            throw new RuntimeException('Lambang resmi Provinsi Jawa Barat untuk kop surat tidak ditemukan.');
        }

        $verificationUrl = rtrim(config('app.frontend_url'), '/').'/verifikasi/'.$qr->code;
        $templateMetadata = $letter->template?->metadata ?? [];
        $templatePath = $letter->template_source_path ?? ($templateMetadata['word_template_path'] ?? null);
        $variantPaths = $letter->template_source_path === null
            ? ($templateMetadata['word_template_variant_paths'] ?? $templateMetadata['variant_paths'] ?? [])
            : [];
        $templateVariant = $letter->template_source_path === null ? $letter->template_variant : null;
        $masterHeaderHtml = $this->masterTemplates->headerHtmlForTemplate(
            $templateMetadata['official_template_key'] ?? $letter->template_key,
            $templatePath,
            $variantPaths,
            $templateVariant
        );
        $qrSvg = (string) QrCode::format('svg')->size(220)->margin(1)->generate($verificationUrl);
        $signatureDataUri = $letter->signer?->signatureImageDataUri();
        if ($signatureDataUri === null && $letter->signer?->signature_image_path) {
            $signatureDisk = Storage::disk('public');
            $signaturePath = $letter->signer->signature_image_path;
            if (! $signatureDisk->exists($signaturePath)) {
                throw new RuntimeException('Berkas tanda tangan Kepala Sekolah tidak ditemukan.');
            }
            $signatureMime = $signatureDisk->mimeType($signaturePath) ?: 'image/png';
            $signatureDataUri = 'data:'.$signatureMime.';base64,'.base64_encode((string) $signatureDisk->get($signaturePath));
        }
        $pdf = Pdf::loadView('documents.outgoing-letter', [
            'letter' => $letter,
            'issuedDate' => Carbon::parse($letter->issued_at)->locale('id')->translatedFormat('d F Y'),
            'approverName' => $letter->signer?->name,
            'approverPosition' => $letter->signer?->position ?: 'Kepala Sekolah',
            'approverNip' => $letter->signer?->nip,
            'approverRankGrade' => $letter->signer?->rank_grade,
            'letterheadSealDataUri' => 'data:image/png;base64,'.base64_encode((string) file_get_contents($letterheadSealPath)),
            'qrDataUri' => 'data:image/svg+xml;base64,'.base64_encode($qrSvg),
            'signatureDataUri' => $signatureDataUri,
            'verificationUrl' => $verificationUrl,
            'verificationCode' => $qr->code,
            'masterHeaderHtml' => $masterHeaderHtml,
        ])->setPaper($isSppd
            ? [0, 0, 935.4331, 609.4488]
            : [0, 0, 609.4488, 935.4331]);
        $pdf->render();
        $pdf->getDomPDF()->getCanvas()->page_script(
            static function ($pageNumber, $pageCount, $canvas, $fontMetrics): void {
                if ($pageNumber >= $pageCount) {
                    return;
                }

                $text = '…';
                $font = $fontMetrics->getFont('serif');
                $width = $fontMetrics->getTextWidth($text, $font, 12);
                $canvas->page_text(
                    $canvas->get_width() - 56.69 - $width,
                    $canvas->get_height() - 56.69,
                    $text,
                    $font,
                    12
                );
            }
        );
        $pdfOutput = $pdf->output();

        $disk->put($path, $this->attachments->appendToPdf($pdfOutput, $letter->attachments ?? []));

        return $path;
    }

    public function filename(OutgoingLetter $letter): string
    {
        return 'surat-keluar-'.Str::slug($letter->letter_number ?: $letter->registration_number).'.pdf';
    }

    private function path(OutgoingLetter $letter): string
    {
        return "outgoing-letters/final/v5/{$letter->id}.pdf";
    }
}
