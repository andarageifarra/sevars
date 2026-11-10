<?php

namespace App\Http\Resources;

use App\Models\Archive;
use App\Models\IncomingLetter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Archive
 */
class ArchiveResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->archivable_type === IncomingLetter::class ? 'incoming' : 'outgoing',
            'letter' => $this->when(
                $this->relationLoaded('archivable') && $this->archivable !== null,
                fn () => $this->letterSummary()
            ),
            'category' => $this->whenLoaded('category', fn () => $this->category === null ? null : [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'code' => $this->category->code,
            ]),
            'classification' => $this->whenLoaded('classificationCode', fn () => $this->classificationCode === null ? null : [
                'id' => $this->classificationCode->id,
                'code' => $this->classificationCode->code,
                'title' => $this->classificationCode->title,
            ]),
            'retention' => $this->whenLoaded('retention', fn () => $this->retention === null ? null : [
                'id' => $this->retention->id,
                'name' => $this->retention->name,
                'status' => $this->retention->status,
            ]),
            'schedule' => [
                'active_years' => $this->retention_active_years,
                'inactive_years' => $this->retention_inactive_years,
            ],
            'phase' => $this->phase(),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toDateString(),
            'notes' => $this->notes,
            'archiver' => $this->whenLoaded('archiver', fn () => $this->archiver === null ? null : [
                'id' => $this->archiver->id,
                'name' => $this->archiver->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function letterSummary(): array
    {
        $letter = $this->archivable;

        if ($letter instanceof IncomingLetter) {
            return [
                'id' => $letter->id,
                'registration_number' => $letter->registration_number,
                'letter_number' => $letter->letter_number,
                'subject' => $letter->subject,
                'sender' => $letter->sender,
                'received_date' => $letter->received_date?->toDateString(),
                'status' => $letter->status,
            ];
        }

        return [
            'id' => $letter->id,
            'registration_number' => $letter->registration_number,
            'letter_number' => $letter->letter_number,
            'subject' => $letter->subject,
            'status' => $letter->status,
            'signed_at' => $letter->signed_at?->toIso8601String(),
        ];
    }
}
