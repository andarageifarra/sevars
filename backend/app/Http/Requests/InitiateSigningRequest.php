<?php

namespace App\Http\Requests;

use App\Models\OutgoingLetter;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InitiateSigningRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('outgoing_letter');

        return $letter instanceof OutgoingLetter
            && $this->user() !== null
            && $this->user()->can('initiateSigning', $letter);
    }

    /**
     * Sequential signers need distinct positive orders; parallel
     * signers share one round and need no order.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $sequential = $this->input('mode') === Signature::MODE_SEQUENTIAL;

        return [
            'mode' => ['required', 'string', Rule::in(Signature::allowedModes())],
            'signers' => ['required', 'array', 'min:1', 'max:10'],
            'signers.*.user_id' => [
                'required',
                'integer',
                'distinct',
                'exists:users,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $target = User::find($value);
                    if ($target === null || ! $target->isActive()) {
                        $fail('Penandatangan harus akun yang aktif.');
                    }
                },
            ],
            'signers.*.order' => $sequential
                ? ['required', 'integer', 'min:1', 'max:10', 'distinct']
                : ['sometimes', 'nullable', 'integer'],
        ];
    }
}
