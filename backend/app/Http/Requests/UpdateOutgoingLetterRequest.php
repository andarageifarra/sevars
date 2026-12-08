<?php

namespace App\Http\Requests;

use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateOutgoingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('outgoing_letter');

        return $letter instanceof OutgoingLetter
            && $this->user() !== null
            && $this->user()->can('update', $letter);
    }

    /**
     * Status, snapshot, and audit fields are never user-editable.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $letter = $this->route('outgoing_letter');
        $id = $letter instanceof OutgoingLetter ? $letter->id : null;

        return [
            'classification_code_id' => ['sometimes', 'required', 'integer', 'exists:classification_codes,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'security_classification' => ['sometimes', 'string', Rule::in(['B', 'T', 'R', 'SR'])],
            'template_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('letter_templates', 'id')->where('status', LetterTemplate::STATUS_ACTIVE),
            ],
            'template_variant' => ['sometimes', 'nullable', 'string', Rule::in(['individu', 'tabel'])],
            'letter_date' => ['sometimes', 'date'],
            'placeholder_values' => ['sometimes', 'nullable', 'array'],
            'placeholder_values.*' => ['nullable', 'string', 'max:2000'],
            'subject' => ['sometimes', 'string', 'max:255'],
            'content' => ['sometimes', 'string', 'max:100000'],
            'introductory_text' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'closing_text' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'priority' => ['sometimes', 'string', Rule::in(['normal', 'important', 'urgent'])],
            'recipient_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'recipient_position' => ['sometimes', 'nullable', 'string', 'max:255'],
            'recipient_institution' => ['sometimes', 'nullable', 'string', 'max:255'],
            'recipient_address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'recipient_alignment' => ['sometimes', 'string', Rule::in(['left', 'right'])],
            'attachment_note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'attachments' => ['sometimes', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,docx,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! is_array($this->input('placeholder_values'))) {
                return;
            }

            $letter = $this->route('outgoing_letter');
            $template = $this->filled('template_id')
                ? LetterTemplate::find($this->input('template_id'))
                : ($letter instanceof OutgoingLetter ? $letter->template : null);
            if ($template === null) {
                return;
            }

            $allowed = $template->placeholders ?? LetterTemplate::extractPlaceholders($template->body ?? '');
            foreach (array_keys($this->input('placeholder_values')) as $key) {
                if ($key !== 'letter_date' && ! in_array($key, $allowed, true)) {
                    $validator->errors()->add('placeholder_values', "Placeholder '{$key}' tidak dikenal template ini.");
                }
            }
        });
    }
}
