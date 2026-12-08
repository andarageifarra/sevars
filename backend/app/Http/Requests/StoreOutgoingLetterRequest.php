<?php

namespace App\Http\Requests;

use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Services\OutgoingLetterMasterTemplateService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOutgoingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', OutgoingLetter::class);
    }

    /**
     * Letters may be drafted from an active template (content is then
     * snapshotted server-side) or written free-form.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'registration_number' => ['sometimes', 'string', 'max:64'],
            'subject' => ['required', 'string', 'max:255'],
            'classification_code_id' => ['required', 'integer', 'exists:classification_codes,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'security_classification' => ['sometimes', 'string', Rule::in(['B', 'T', 'R', 'SR'])],
            'template_id' => [
                'nullable',
                'integer',
                Rule::exists('letter_templates', 'id')->where('status', LetterTemplate::STATUS_ACTIVE),
            ],
            'template_variant' => ['sometimes', 'nullable', 'string', Rule::in(['individu', 'tabel'])],
            'letter_date' => ['sometimes', 'date'],
            'placeholder_values' => ['sometimes', 'nullable', 'array'],
            'placeholder_values.*' => ['nullable', 'string', 'max:2000'],
            'content' => ['required_without:template_id', 'nullable', 'string', 'max:100000'],
            'introductory_text' => ['nullable', 'string', 'max:10000'],
            'closing_text' => ['nullable', 'string', 'max:10000'],
            'priority' => ['sometimes', 'string', Rule::in(['normal', 'important', 'urgent'])],
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'recipient_position' => ['nullable', 'string', 'max:255'],
            'recipient_institution' => ['nullable', 'string', 'max:255'],
            'recipient_address' => ['nullable', 'string', 'max:2000'],
            'recipient_alignment' => ['sometimes', 'string', Rule::in(['left', 'right'])],
            'attachment_note' => ['nullable', 'string', 'max:255'],
            'attachments' => ['sometimes', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,docx,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('template_id')) {
                return;
            }

            $template = LetterTemplate::find($this->input('template_id'));
            if ($template === null) {
                return;
            }

            $metadata = $template->metadata ?? [];
            $masterTemplates = app(OutgoingLetterMasterTemplateService::class);
            $variants = $masterTemplates->documentVariantsForTemplate(
                $metadata['official_template_key'] ?? null,
                $metadata['word_template_path'] ?? null,
                $metadata['word_template_variant_paths'] ?? []
            );
            $variantIds = array_column($variants, 'id');
            if ($this->filled('template_variant') && ! in_array($this->input('template_variant'), $variantIds, true)) {
                $validator->errors()->add('template_variant', 'Variasi template yang dipilih tidak tersedia.');
            }

            if (is_array($this->input('placeholder_values'))) {
                $allowed = $template->placeholders ?? LetterTemplate::extractPlaceholders($template->body ?? '');
                foreach (array_keys($this->input('placeholder_values')) as $key) {
                    if ($key !== 'letter_date' && ! in_array($key, $allowed, true)) {
                        $validator->errors()->add('placeholder_values', "Placeholder '{$key}' tidak dikenal template ini.");
                    }
                }
            }
        });
    }
}
