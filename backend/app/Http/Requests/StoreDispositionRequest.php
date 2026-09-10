<?php

namespace App\Http\Requests;

use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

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
            'instruction' => ['required', 'string', 'max:2000'],
        ];
    }
}
