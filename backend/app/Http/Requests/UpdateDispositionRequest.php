<?php

namespace App\Http\Requests;

use App\Models\Disposition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDispositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $disposition = $this->route('disposition');

        return $disposition instanceof Disposition
            && $this->user() !== null
            && $this->user()->can('update', $disposition);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'instructions' => ['required_without:instruction', 'array', 'min:1'],
            'instructions.*' => ['required', 'string', Rule::in(Disposition::allowedInstructions()), 'distinct'],
            'instruction' => ['required_without:instructions', 'string', Rule::in(Disposition::allowedInstructions())],
            'instruction_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'due_at' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
