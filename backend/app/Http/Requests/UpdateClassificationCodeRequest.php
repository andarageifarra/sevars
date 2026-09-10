<?php

namespace App\Http\Requests;

use App\Models\ClassificationCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClassificationCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $code = $this->route('classification_code');

        return $code instanceof ClassificationCode
            && $this->user() !== null
            && $this->user()->can('update', $code);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $code = $this->route('classification_code');
        $id = $code instanceof ClassificationCode ? $code->id : null;

        return [
            'code' => ['sometimes', 'string', 'max:32', Rule::unique('classification_codes', 'code')->ignore($id)],
            'title' => ['sometimes', 'string', 'max:128'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
