<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\QrVerification;
use Illuminate\Http\JsonResponse;

class VerifyController extends Controller
{
    /**
     * Public document verification. No authentication required by
     * design — the code itself is the unguessable credential.
     * Scan counts accrue after Kepala Sekolah completes TTE and activates its QR.
     */
    public function show(string $code): JsonResponse
    {
        $qr = QrVerification::with('outgoingLetter.signer')
            ->where('code', $code)
            ->first();

        if ($qr === null) {
            return response()->json([
                'message' => 'Kode verifikasi tidak ditemukan.',
                'data' => ['active' => false, 'found' => false],
            ], 404);
        }

        $letter = $qr->outgoingLetter;

        if (! $qr->is_active || $letter === null) {
            return response()->json([
                'message' => 'Surat belum diterbitkan dan belum memenuhi syarat verifikasi.',
                'data' => ['active' => false, 'found' => true],
            ], 200);
        }

        $qr->increment('scan_count');

        return response()->json([
            'message' => 'Surat ini telah diterbitkan secara resmi melalui SEVARS. Data penandatangan, nomor surat, dan status penerbitan tercatat di sistem.',
            'data' => [
                'active' => true,
                'found' => true,
                'letter' => [
                    'registration_number' => $letter->registration_number,
                    'letter_number' => $letter->letter_number,
                    'subject' => $letter->subject,
                    'status' => $letter->status,
                    'signed_at' => $letter->signed_at?->toIso8601String(),
                    'signer' => $letter->signer?->name,
                ],
                'scan_count' => $qr->scan_count,
            ],
        ]);
    }
}
