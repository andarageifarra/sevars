<?php

namespace App\Http\Requests;

use App\Models\ClassificationCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateClassificationCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $code = $this->route('classification_code');

        return $code instanceof ClassificationCode
            && $this->user() !== null
            && $this->user()->can('update', $code);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $code = $this->route('classification_code');
        $id = $code instanceof ClassificationCode ? $code->id : null;

        return [
            'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('classification_codes', 'id')->where('is_active', true), Rule::notIn([$id])],
            'code' => ['sometimes', 'string', 'max:32', Rule::unique('classification_codes', 'code')->ignore($id)],
            'title' => ['sometimes', 'string', 'max:128'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $code = $this->route('classification_code');
                $parentId = $this->input('parent_id');

                if (! $code instanceof ClassificationCode) {
                    return;
                }

                if (is_numeric($parentId)) {
                    $visited = [];
                    $ancestor = ClassificationCode::query()->find((int) $parentId);
                    while ($ancestor !== null) {
                        if ($ancestor->id === $code->id || isset($visited[$ancestor->id])) {
                            $validator->errors()->add('parent_id', 'Klasifikasi tidak dapat menjadi anak dari dirinya sendiri atau turunannya.');

                            return;
                        }

                        $visited[$ancestor->id] = true;
                        $ancestor = $ancestor->parent_id
                            ? ClassificationCode::query()->find($ancestor->parent_id)
                            : null;
                    }
                }

                if ($this->has('is_active') && ! $this->boolean('is_active')) {
                    $activeDescendantExists = ClassificationCode::query()
                        ->whereIn('id', $code->descendantIds(false))
                        ->where('is_active', true)
                        ->exists();
                    if ($activeDescendantExists) {
                        $validator->errors()->add('is_active', 'Nonaktifkan subklasifikasi aktif terlebih dahulu.');
                    }
                }
            },
        ];
    }
}
