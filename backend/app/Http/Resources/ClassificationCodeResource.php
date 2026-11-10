<?php

namespace App\Http\Resources;

use App\Models\ClassificationCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ClassificationCode
 */
class ClassificationCodeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'code' => $this->parent->code,
                'title' => $this->parent->title,
            ] : null),
            'code' => $this->code,
            'title' => $this->title,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'children_count' => $this->whenCounted('children'),
            'archives_count' => $this->whenCounted('archives'),
            'retentions_count' => $this->whenCounted('retentions'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
