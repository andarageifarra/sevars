<?php

namespace App\Http\Requests;

use App\Models\IncomingLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIncomingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', IncomingLetter::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'registration_number' => ['sometimes', 'string', 'max:64'],
            'letter_number' => ['required', 'string', 'max:128'],
            'classification_code_id' => ['sometimes', 'nullable', 'integer', 'exists:classification_codes,id'],
            'letter_date' => ['required', 'date'],
            'received_date' => ['required', 'date', 'after_or_equal:letter_date'],
            'sender' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'priority' => ['sometimes', 'string', Rule::in(IncomingLetter::allowedPriorities())],
            'letter_nature' => ['required', 'string', Rule::in(['very_urgent', 'urgent', 'confidential'])],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/jpeg,image/png', 'max:10240'],
        ];
    }
}
