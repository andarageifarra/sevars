<?php

namespace App\Http\Requests;

use App\Models\IncomingLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIncomingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('incoming_letter');

        return $letter instanceof IncomingLetter
            && $this->user() !== null
            && $this->user()->can('update', $letter);
    }

    /**
     * Status and audit fields are never user-editable.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $letter = $this->route('incoming_letter');
        $id = $letter instanceof IncomingLetter ? $letter->id : null;

        return [
            'classification_code_id' => ['sometimes', 'nullable', 'integer', 'exists:classification_codes,id'],
            'letter_number' => ['sometimes', 'string', 'max:128'],
            'letter_date' => ['sometimes', 'date'],
            'received_date' => ['sometimes', 'date'],
            'sender' => ['sometimes', 'string', 'max:255'],
            'subject' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'priority' => ['sometimes', 'string', Rule::in(IncomingLetter::allowedPriorities())],
            'letter_nature' => ['sometimes', 'nullable', 'string', Rule::in(['very_urgent', 'urgent', 'confidential'])],
            'file' => ['sometimes', 'nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/jpeg,image/png', 'max:10240'],
            'remove_file' => ['sometimes', 'boolean'],
        ];
    }
}
