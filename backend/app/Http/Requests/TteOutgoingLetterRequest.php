<?php

namespace App\Http\Requests;

use App\Models\OutgoingLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TteOutgoingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('outgoing_letter');

        return $letter instanceof OutgoingLetter
            && $this->user() !== null
            && $this->user()->can('tte', $letter);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
            'signature_type' => ['required', 'string', Rule::in(['electronic', 'wet'])],
        ];
    }
}
