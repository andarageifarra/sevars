<?php

namespace App\Http\Resources;

use App\Models\Retention;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Retention
 */
class RetentionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'classification' => $this->whenLoaded('classificationCode', fn () => $this->classificationCode === null ? null : [
                'id' => $this->classificationCode->id,
                'code' => $this->classificationCode->code,
                'title' => $this->classificationCode->title,
            ]),
            'active_years' => $this->active_years,
            'inactive_years' => $this->inactive_years,
            'total_years' => $this->totalYears(),
            'status' => $this->status,
            'description' => $this->description,
            'archives_count' => $this->whenCounted('archives'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
