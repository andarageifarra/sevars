<?php

namespace App\Http\Requests;

use App\Models\LetterTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLetterTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('letter_template');

        return $template instanceof LetterTemplate
            && $this->user() !== null
            && $this->user()->can('update', $template);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:128'],
            'category' => ['sometimes', 'nullable', 'string', 'max:128'],
            'type' => ['sometimes', 'string', Rule::in(['resmi', 'dinas', 'internal'])],
            'body' => ['sometimes', 'string', 'max:50000'],
            'status' => ['sometimes', 'string', Rule::in(LetterTemplate::allowedStatuses())],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ];
    }
}
