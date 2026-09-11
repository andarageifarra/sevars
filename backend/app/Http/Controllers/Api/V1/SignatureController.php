<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SignatureResource;
use App\Models\OutgoingLetter;
use App\Models\QrVerification;
use App\Models\Signature;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SignatureController extends Controller
{
    /**
     * Pending Internal Signature (Demo) slots assigned to the
     * authenticated user, newest first.
     */
    public function mySignatures(Request $request): JsonResponse
    {
        $signatures = Signature::with(['outgoingLetter', 'signer'])
            ->where('signer_id', $request->user()->id)
            ->where('status', Signature::STATUS_PENDING)
            ->orderByDesc('id')
            ->paginate(15);

        return SignatureResource::collection($signatures)->response();
    }

    /**
     * Sign an assigned slot. Sequential turn-taking is enforced by
     * policy; when the last slot signs, the letter is marked signed
     * and its QR verification activates.
     */
    public function sign(Request $request, Signature $signature): JsonResponse
    {
        Gate::authorize('sign', $signature);

        $letter = $signature->outgoingLetter;
        $now = now();

        $signature->forceFill([
            'status' => Signature::STATUS_SIGNED,
            'signed_at' => $now,
            'payload_hash' => hash('sha256', implode('|', [
                $letter->content,
                $letter->id,
                $signature->signer_id,
                $now->toIso8601String(),
            ])),
        ])->save();

        $remaining = Signature::where('outgoing_letter_id', $letter->id)
            ->where('status', Signature::STATUS_PENDING)
            ->count();

        if ($remaining === 0) {
            $letter->forceFill([
                'status' => OutgoingLetter::STATUS_SIGNED,
                'signed_at' => $now,
            ])->save();

            QrVerification::ensureFor($letter->id)
                ->forceFill(['is_active' => true, 'activated_at' => $now])
                ->save();
        }

        $signature->load('signer');

        ActivityLogger::log('signatures.sign', $signature, "Dokumen {$letter->registration_number} ditandatangani.");

        return response()->json([
            'message' => $remaining === 0
                ? 'Dokumen ditandatangani. Seluruh putaran selesai dan QR verifikasi aktif.'
                : 'Dokumen ditandatangani.',
            'data' => new SignatureResource($signature),
        ]);
    }
}
