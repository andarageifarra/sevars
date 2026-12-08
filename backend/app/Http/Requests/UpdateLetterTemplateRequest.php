<?php

namespace App\Http\Requests;

use App\Models\LetterTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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
            'docx_file' => ['sometimes', 'file', 'mimes:docx', 'max:20480'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->hasFile('docx_file')) {
                return;
            }

            $template = $this->route('letter_template');
            $metadata = $template instanceof LetterTemplate ? ($template->metadata ?? []) : [];
            if (! is_string($metadata['word_template_path'] ?? null)) {
                $validator->errors()->add('docx_file', 'Unggah file DOCX untuk template ini.');
            }
        });
    }
}
