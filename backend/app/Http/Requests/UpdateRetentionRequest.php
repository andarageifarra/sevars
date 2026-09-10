<?php

namespace App\Http\Requests;

use App\Models\Retention;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRetentionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $retention = $this->route('retention');

        return $retention instanceof Retention
            && $this->user() !== null
            && $this->user()->can('update', $retention);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:128'],
            'classification_code_id' => ['sometimes', 'nullable', 'integer', 'exists:classification_codes,id'],
            'active_years' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'inactive_years' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(Retention::allowedStatuses())],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
