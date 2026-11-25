<?php

namespace App\Http\Requests;

use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'security_classification' => ['sometimes', 'string', Rule::in(['B', 'T', 'R', 'SR'])],
            'template_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('letter_templates', 'id')->where('status', LetterTemplate::STATUS_ACTIVE),
            ],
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
}
