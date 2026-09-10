<?php

namespace App\Http\Requests;

use App\Models\Retention;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRetentionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', Retention::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:128'],
            'classification_code_id' => ['nullable', 'integer', 'exists:classification_codes,id'],
            'active_years' => ['required', 'integer', 'min:0', 'max:100'],
            'inactive_years' => ['required', 'integer', 'min:0', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(Retention::allowedStatuses())],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
