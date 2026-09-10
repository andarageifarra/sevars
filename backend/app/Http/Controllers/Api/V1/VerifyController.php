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
     * Scan counts only accrue on active (signed) documents.
     */
    public function show(string $code): JsonResponse
    {
        $qr = QrVerification::with(['outgoingLetter.signatures.signer'])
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
                'message' => 'Dokumen belum memenuhi syarat verifikasi (belum selesai ditandatangani).',
                'data' => ['active' => false, 'found' => true],
            ], 200);
        }

        $qr->increment('scan_count');

        return response()->json([
            'message' => 'Dokumen terverifikasi.',
            'data' => [
                'active' => true,
                'found' => true,
                'letter' => [
                    'registration_number' => $letter->registration_number,
                    'letter_number' => $letter->letter_number,
                    'subject' => $letter->subject,
                    'status' => $letter->status,
                    'signed_at' => $letter->signed_at?->toIso8601String(),
                ],
                'signatures' => $letter->signatures->map(fn ($signature) => [
                    'signer' => $signature->signer?->name,
                    'order' => $signature->sign_order,
                    'mode' => $signature->mode,
                    'status' => $signature->status,
                    'signed_at' => $signature->signed_at?->toIso8601String(),
                    'payload_hash' => $signature->payload_hash,
                ]),
                'scan_count' => $qr->scan_count,
            ],
        ]);
    }
}
