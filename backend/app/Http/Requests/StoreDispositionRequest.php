<?php

namespace App\Http\Requests;

use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDispositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $letter = $this->route('incoming_letter');

        return $letter instanceof IncomingLetter
            && $this->user() !== null
            && $this->user()->can('create', [Disposition::class, $letter]);
    }

    /**
     * Recipients must be active accounts — role/slug never trusted
     * from the client; only the user id is accepted.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to_user_id' => [
                'required',
                'integer',
                'exists:users,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $target = User::find($value);
                    if ($target === null || ! $target->isActive()) {
                        $fail('Penerima disposisi harus akun yang aktif.');
                    }
                },
            ],
            'instruction' => ['required', 'string', Rule::in(Disposition::allowedInstructions())],
            'instruction_note' => ['nullable', 'string', 'max:2000'],
            'target_unit' => ['required', 'string', Rule::in(array_keys(Disposition::allowedTargetUnits()))],
            'due_at' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
