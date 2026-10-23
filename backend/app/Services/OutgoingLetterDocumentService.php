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
    public function __construct(private readonly OutgoingLetterAttachmentService $attachments) {}

    public function ensureStored(OutgoingLetter $letter): string
    {
        $path = $this->path($letter);
        $disk = Storage::disk('local');

        if ($disk->exists($path)) {
            return $path;
        }

        $letter->loadMissing(['qrVerification', 'signer']);
        $qr = $letter->qrVerification;

        if ($qr === null || ! $qr->is_active || $letter->letter_number === null) {
            throw new RuntimeException('Surat belum memiliki nomor resmi dan QR verifikasi aktif.');
        }

        $logoPath = public_path('logo_11.png');
        if (! is_file($logoPath)) {
            throw new RuntimeException('Logo resmi SMKN 11 Bandung tidak ditemukan.');
        }

        $verificationUrl = rtrim(config('app.frontend_url'), '/').'/verifikasi/'.$qr->code;
        $qrSvg = (string) QrCode::format('svg')->size(220)->margin(1)->generate($verificationUrl);
        $signatureDataUri = null;
        if ($letter->signer?->signature_image_path) {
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
            'logoDataUri' => 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath)),
            'qrDataUri' => 'data:image/svg+xml;base64,'.base64_encode($qrSvg),
            'signatureDataUri' => $signatureDataUri,
            'verificationUrl' => $verificationUrl,
            'verificationCode' => $qr->code,
        ])->setPaper('a4')->output();

        $disk->put($path, $this->attachments->appendToPdf($pdf, $letter->attachments ?? []));

        return $path;
    }

    public function filename(OutgoingLetter $letter): string
    {
        return 'surat-keluar-'.Str::slug($letter->letter_number ?: $letter->registration_number).'.pdf';
    }

    private function path(OutgoingLetter $letter): string
    {
        return "outgoing-letters/final/v2/{$letter->id}.pdf";
    }
}
