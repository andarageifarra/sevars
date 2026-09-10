<?php

namespace App\Http\Requests;

use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOutgoingLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', OutgoingLetter::class);
    }

    /**
     * Letters may be drafted from an active template (content is then
     * snapshotted server-side) or written free-form.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'registration_number' => ['required', 'string', 'max:64', 'unique:outgoing_letters,registration_number'],
            'subject' => ['required', 'string', 'max:255'],
            'template_id' => [
                'nullable',
                'integer',
                Rule::exists('letter_templates', 'id')->where('status', LetterTemplate::STATUS_ACTIVE),
            ],
            'placeholder_values' => ['sometimes', 'nullable', 'array'],
            'placeholder_values.*' => ['nullable', 'string', 'max:2000'],
            'content' => ['required_without:template_id', 'nullable', 'string', 'max:100000'],
            'priority' => ['sometimes', 'string', Rule::in(['normal', 'important', 'urgent'])],
        ];
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Validation\Validator $validator): void {
            if (! $this->filled('template_id') || ! is_array($this->input('placeholder_values'))) {
                return;
            }

            $template = LetterTemplate::find($this->input('template_id'));
            if ($template === null) {
                return;
            }

            $allowed = $template->placeholders ?? LetterTemplate::extractPlaceholders($template->body);
            foreach (array_keys($this->input('placeholder_values')) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add('placeholder_values', "Placeholder '{$key}' tidak dikenal template ini.");
                }
            }
        });
    }
}
