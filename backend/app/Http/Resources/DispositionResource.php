<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Disposition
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
            ]),
            'to' => $this->whenLoaded('toUser', fn () => [
                'id' => $this->toUser->id,
                'name' => $this->toUser->name,
            ]),
            'instruction' => $this->instruction,
            'note' => $this->note,
            'status' => $this->status,
            'responded_at' => $this->responded_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
