<?php

namespace App\Http\Requests;

use App\Models\ClassificationCode;
use Illuminate\Foundation\Http\FormRequest;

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
            'parent_id' => ['nullable', 'integer', 'exists:classification_codes,id'],
            'code' => ['required', 'string', 'max:32', 'unique:classification_codes,code'],
            'title' => ['required', 'string', 'max:128'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
