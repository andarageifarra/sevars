<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\OutgoingLetter
 */
class OutgoingLetterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'registration_number' => $this->registration_number,
            'letter_number' => $this->letter_number,
            'subject' => $this->subject,
            'content' => $this->content,
            'placeholder_values' => $this->placeholder_values,
            'template' => $this->whenLoaded('template', fn () => [
                'id' => $this->template->id,
                'name' => $this->template->name,
            ]),
            'template_name' => $this->template_name,
            'priority' => $this->priority,
            'status' => $this->status,
            'signing_mode' => $this->signing_mode,
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'reviews' => OutgoingLetterReviewResource::collection($this->whenLoaded('reviews')),
            'reviews_count' => $this->whenCounted('reviews'),
            'archive' => $this->whenLoaded('archive', fn () => [
                'id' => $this->archive->id,
                'phase' => $this->archive->phase(),
                'archived_at' => $this->archive->archived_at?->toIso8601String(),
                'expires_at' => $this->archive->expires_at?->toDateString(),
            ]),
            'approvals' => OutgoingLetterApprovalResource::collection($this->whenLoaded('approvals')),
            'signatures' => SignatureResource::collection($this->whenLoaded('signatures')),
            'qr' => $this->whenLoaded('qrVerification', fn () => [
                'code' => $this->qrVerification->code,
                'is_active' => $this->qrVerification->is_active,
                'activated_at' => $this->qrVerification->activated_at?->toIso8601String(),
            ]),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'issued_at' => $this->issued_at?->toIso8601String(),
            'signed_at' => $this->signed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
