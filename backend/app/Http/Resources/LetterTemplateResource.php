<?php

namespace App\Http\Resources;

use App\Models\LetterTemplate;
use App\Services\OutgoingLetterMasterTemplateService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LetterTemplate
 */
class LetterTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $metadata = $this->metadata ?? [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,
            'type' => $this->type,
            'placeholders' => str_starts_with(
                (string) ($metadata['word_template_path'] ?? ''),
                'templates/uploads/'
            ) ? ($this->placeholders ?? []) : [],
            'is_uploaded_docx' => str_starts_with(
                (string) ($metadata['word_template_path'] ?? ''),
                'templates/uploads/'
            ),
            'status' => $this->status,
            'metadata' => $this->metadata,
            'document_variants' => app(OutgoingLetterMasterTemplateService::class)
                ->documentVariantsForTemplate(
                    $metadata['official_template_key'] ?? null,
                    $metadata['word_template_path'] ?? null,
                    $metadata['word_template_variant_paths'] ?? []
                ),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'outgoing_letters_count' => $this->whenCounted('outgoingLetters'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
