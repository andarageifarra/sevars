<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\IncomingLetter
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
            'letter_number' => $this->letter_number,
            'letter_date' => $this->letter_date?->toDateString(),
            'received_date' => $this->received_date?->toDateString(),
            'sender' => $this->sender,
            'subject' => $this->subject,
            'description' => $this->description,
            'priority' => $this->priority,
            'status' => $this->status,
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
