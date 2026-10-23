<?php

namespace App\Http\Requests;

use App\Models\IncomingLetter;
use Illuminate\Foundation\Http\FormRequest;

class VerifyIncomingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('incoming_letter');

        return $letter instanceof IncomingLetter
            && $this->user() !== null
            && $this->user()->can('verify', $letter);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
