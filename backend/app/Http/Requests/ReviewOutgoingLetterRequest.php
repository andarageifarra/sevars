<?php

namespace App\Http\Requests;

use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterReview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewOutgoingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('outgoing_letter');

        return $letter instanceof OutgoingLetter
            && $this->user() !== null
            && $this->user()->can('review', $letter);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in(OutgoingLetterReview::allowedDecisions())],
            'note' => ['nullable', 'string', 'max:2000', 'required_if:decision,'.OutgoingLetterReview::DECISION_REJECT],
        ];
    }
}
