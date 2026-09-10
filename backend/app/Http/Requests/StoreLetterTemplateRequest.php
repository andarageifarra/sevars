<?php

namespace App\Http\Requests;

use App\Models\LetterTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLetterTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', LetterTemplate::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:128'],
            'category' => ['nullable', 'string', 'max:128'],
            'type' => ['sometimes', 'string', Rule::in(['resmi', 'dinas', 'internal'])],
            'body' => ['required', 'string', 'max:50000'],
            'status' => ['sometimes', 'string', Rule::in(LetterTemplate::allowedStatuses())],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ];
    }
}
