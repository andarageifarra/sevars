<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User
            && $this->user() !== null
            && $this->user()->can('update', $target);
    }

    /**
     * Only admins may change role_id / status; those keys are stripped
     * for everyone else so profile edits can never escalate privilege.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $target = $this->route('user');
        $targetId = $target instanceof User ? $target->id : null;

        $rules = [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', 'regex:/^[A-Z0-9._%+-]+@gmail\.com$/i', Rule::unique('users', 'email')->ignore($targetId)],
            'password' => ['sometimes', 'string', 'min:8', 'confirmed'],
            'nip' => ['sometimes', 'nullable', 'string', 'max:32', Rule::unique('users', 'nip')->ignore($targetId)],
            'rank_grade' => ['sometimes', 'nullable', 'string', 'max:64'],
            'position' => ['sometimes', 'nullable', 'string', 'max:128'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];

        if ($this->user() !== null && $this->user()->isAdmin()) {
            $rules['role_id'] = ['sometimes', 'integer', 'exists:roles,id'];
            $rules['status'] = ['sometimes', 'string', Rule::in(User::allowedStatuses())];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.regex' => 'Email harus menggunakan domain @gmail.com.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): mixed
    {
        $validated = parent::validated($key, $default);

        if (is_array($validated) && ($this->user() === null || ! $this->user()->isAdmin())) {
            unset($validated['role_id'], $validated['status']);
        }

        return $validated;
    }
}
