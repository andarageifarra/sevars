<?php

namespace App\Http\Requests;

use App\Models\Disposition;
use Illuminate\Foundation\Http\FormRequest;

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
            'instruction' => ['required', 'string', 'max:2000'],
        ];
    }
}
