<?php

namespace App\Http\Requests;

use App\Models\Disposition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondDispositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $disposition = $this->route('disposition');

        return $disposition instanceof Disposition
            && $this->user() !== null
            && $this->user()->can('respond', $disposition);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in([Disposition::STATUS_IN_PROGRESS, Disposition::STATUS_COMPLETED])],
            'note' => ['nullable', 'string', 'max:2000', 'required_if:status,'.Disposition::STATUS_COMPLETED],
        ];
    }

    /**
     * Forward-only transitions are enforced in the controller so the
     * API can return a precise 422 message.
     */
    public function targetStatus(): string
    {
        return $this->string('status')->toString();
    }
}
