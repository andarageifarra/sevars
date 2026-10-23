<?php

namespace App\Http\Resources;

use App\Models\Signature;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Signature
 */
class SignatureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'outgoing_letter_id' => $this->outgoing_letter_id,
            'signer' => $this->whenLoaded('signer', fn () => [
                'id' => $this->signer->id,
                'name' => $this->signer->name,
            ]),
            'mode' => $this->mode,
            'sign_order' => $this->sign_order,
            'status' => $this->status,
            'letter' => $this->whenLoaded('outgoingLetter', fn () => [
                'id' => $this->outgoingLetter->id,
                'registration_number' => $this->outgoingLetter->registration_number,
                'subject' => $this->outgoingLetter->subject,
                'status' => $this->outgoingLetter->status,
            ]),
            'is_turn' => $this->when(
                $request->user() !== null,
                fn () => $this->signer_id === $request->user()->id && $this->isTurn()
            ),
            'signed_at' => $this->signed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
