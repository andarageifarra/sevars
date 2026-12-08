<?php

namespace App\Http\Resources;

use App\Models\OutgoingLetter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OutgoingLetter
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
            'agenda_sequence' => $this->agenda_sequence,
            'agenda_year' => $this->agenda_year,
            'letter_number' => $this->letter_number,
            'subject' => $this->subject,
            'content' => $this->content,
            'introductory_text' => $this->introductory_text,
            'closing_text' => $this->closing_text,
            'recipient_name' => $this->recipient_name,
            'recipient_position' => $this->recipient_position,
            'recipient_institution' => $this->recipient_institution,
            'recipient_address' => $this->recipient_address,
            'recipient_alignment' => $this->recipient_alignment,
            'attachment_note' => $this->attachment_note,
            'attachments' => collect($this->attachments ?? [])->map(fn (array $attachment) => [
                'name' => $attachment['name'] ?? 'Lampiran',
                'mime' => $attachment['mime'] ?? 'application/octet-stream',
                'size' => $attachment['size'] ?? 0,
            ])->values(),
            'placeholder_values' => $this->placeholder_values,
            'template' => $this->whenLoaded('template', fn () => [
                'id' => $this->template->id,
                'name' => $this->template->name,
            ]),
            'template_name' => $this->template_name,
            'template_key' => $this->template_key,
            'template_variant' => $this->template_variant,
            'is_raw_docx' => $this->template_source_path !== null,
            'is_uploaded_docx' => str_starts_with(
                (string) $this->template_source_path,
                'templates/uploads/'
            ),
            'classification_code' => $this->whenLoaded('classificationCode', fn () => [
                'id' => $this->classificationCode->id,
                'code' => $this->classificationCode->code,
                'title' => $this->classificationCode->title,
            ]),
            'classification_code_id' => $this->classification_code_id,
            'classification_code_snapshot' => $this->classification_code_snapshot,
            'security_classification' => $this->security_classification,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category === null ? null : [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'code' => $this->category->code,
            ]),
            'priority' => $this->priority,
            'status' => $this->status,
            'signing_mode' => $this->signing_mode,
            'signature_type' => $this->signature_type,
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'reviews' => OutgoingLetterReviewResource::collection($this->whenLoaded('reviews')),
            'reviews_count' => $this->whenCounted('reviews'),
            'archive' => $this->whenLoaded('archive', fn () => [
                'id' => $this->archive->id,
                'classification_code_id' => $this->archive->classification_code_id,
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
            'signer' => $this->whenLoaded('signer', fn () => $this->signer === null ? null : [
                'id' => $this->signer->id,
                'name' => $this->signer->name,
                'position' => $this->signer->position,
            ]),
            'signed_document' => $this->signed_file_path === null ? null : [
                'name' => $this->signed_file_name,
                'mime' => $this->signed_file_mime,
                'size' => $this->signed_file_size,
                'download_url' => "/api/v1/outgoing-letters/{$this->id}/signed-file",
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
