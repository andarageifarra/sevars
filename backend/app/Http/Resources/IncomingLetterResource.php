<?php

namespace App\Http\Resources;

use App\Models\IncomingLetter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IncomingLetter
 */
class IncomingLetterResource extends JsonResource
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
            'classification_code_id' => $this->classification_code_id,
            'classification_code' => $this->whenLoaded('classificationCode', fn () => [
                'id' => $this->classificationCode->id,
                'code' => $this->classificationCode->code,
                'title' => $this->classificationCode->title,
            ]),
            'letter_number' => $this->letter_number,
            'letter_date' => $this->letter_date?->toDateString(),
            'received_date' => $this->received_date?->toDateString(),
            'sender' => $this->sender,
            'subject' => $this->subject,
            'description' => $this->description,
            'priority' => $this->priority,
            'letter_nature' => $this->letter_nature,
            'status' => $this->status,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verified_by' => $this->whenLoaded('verifier', fn () => $this->verifier === null ? null : [
                'id' => $this->verifier->id,
                'name' => $this->verifier->name,
            ]),
            'file' => $this->when($this->hasFile(), fn () => [
                'name' => $this->file_name,
                'mime' => $this->file_mime,
                'size' => $this->file_size,
                'download_url' => "/api/v1/incoming-letters/{$this->id}/file",
            ]),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'dispositions' => DispositionResource::collection($this->whenLoaded('dispositions')),
            'dispositions_count' => $this->whenCounted('dispositions'),
            'archive' => $this->whenLoaded('archive', fn () => [
                'id' => $this->archive->id,
                'phase' => $this->archive->phase(),
                'archived_at' => $this->archive->archived_at?->toIso8601String(),
                'expires_at' => $this->archive->expires_at?->toDateString(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
