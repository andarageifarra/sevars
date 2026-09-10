<?php

namespace App\Http\Requests;

use App\Models\OutgoingLetter;
use Illuminate\Foundation\Http\FormRequest;

class ApproveOutgoingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('outgoing_letter');

        return $letter instanceof OutgoingLetter
            && $this->user() !== null
            && $this->user()->can('approve', $letter);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
