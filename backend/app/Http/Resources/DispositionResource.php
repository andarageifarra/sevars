<?php

namespace App\Http\Resources;

use App\Models\Disposition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Disposition
 */
class DispositionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'incoming_letter_id' => $this->incoming_letter_id,
            'from' => $this->whenLoaded('fromUser', fn () => [
                'id' => $this->fromUser->id,
                'name' => $this->fromUser->name,
                'nip' => $this->fromUser->nip,
            ]),
            'to' => $this->whenLoaded('toUser', fn () => [
                'id' => $this->toUser->id,
                'name' => $this->toUser->name,
            ]),
            'instruction' => $this->instruction,
            'instructions' => $this->instructions ?: [$this->instruction],
            'instruction_note' => $this->instruction_note,
            'batch_id' => $this->batch_id,
            'target_unit' => $this->target_unit,
            'target_unit_label' => Disposition::allowedTargetUnits()[$this->target_unit] ?? null,
            'due_at' => $this->due_at?->toIso8601String(),
            'forwarded_at' => $this->forwarded_at?->toIso8601String(),
            'deadline_status' => $this->deadlineStatus(),
            'note' => $this->note,
            'status' => $this->status,
            'responded_at' => $this->responded_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'incoming_letter' => $this->whenLoaded('incomingLetter', fn () => [
                'id' => $this->incomingLetter->id,
                'registration_number' => $this->incomingLetter->registration_number,
                'letter_number' => $this->incomingLetter->letter_number,
                'subject' => $this->incomingLetter->subject,
                'status' => $this->incomingLetter->status,
            ]),
        ];
    }
}
