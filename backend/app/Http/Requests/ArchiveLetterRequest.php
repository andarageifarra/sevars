<?php

namespace App\Http\Requests;

use App\Models\Retention;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ArchiveLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('incoming_letter') ?? $this->route('outgoing_letter');

        return $letter !== null
            && $this->user() !== null
            && $this->user()->can('archive', $letter);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'classification_code_id' => ['sometimes', 'nullable', 'integer', 'exists:classification_codes,id'],
            'retention_id' => [
                'required',
                'integer',
                Rule::exists('retentions', 'id')->where('status', Retention::STATUS_ACTIVE),
            ],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
