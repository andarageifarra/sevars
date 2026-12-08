<?php

namespace App\Http\Requests;

use App\Models\LetterTemplate;
use Illuminate\Foundation\Http\FormRequest;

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
            'docx_file' => ['required', 'file', 'mimes:docx', 'max:20480'],
        ];
    }
}
