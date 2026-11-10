<?php

namespace App\Http\Requests;

use App\Models\ClassificationCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClassificationCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', ClassificationCode::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer', Rule::exists('classification_codes', 'id')->where('is_active', true)],
            'code' => ['required', 'string', 'max:32', 'unique:classification_codes,code'],
            'title' => ['required', 'string', 'max:128'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
