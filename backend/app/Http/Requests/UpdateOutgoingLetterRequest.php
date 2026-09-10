<?php

namespace App\Http\Requests;

use App\Models\OutgoingLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOutgoingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('outgoing_letter');

        return $letter instanceof OutgoingLetter
            && $this->user() !== null
            && $this->user()->can('update', $letter);
    }

    /**
     * Status, snapshot, and audit fields are never user-editable.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $letter = $this->route('outgoing_letter');
        $id = $letter instanceof OutgoingLetter ? $letter->id : null;

        return [
            'registration_number' => ['sometimes', 'string', 'max:64', Rule::unique('outgoing_letters', 'registration_number')->ignore($id)],
            'subject' => ['sometimes', 'string', 'max:255'],
            'content' => ['sometimes', 'string', 'max:100000'],
            'priority' => ['sometimes', 'string', Rule::in(['normal', 'important', 'urgent'])],
        ];
    }
}
