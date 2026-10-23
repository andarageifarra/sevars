<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category instanceof Category
            && $this->user() !== null
            && $this->user()->can('update', $category);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $id = $category instanceof Category ? $category->id : null;

        return [
            'name' => ['sometimes', 'string', 'max:128', Rule::unique('categories', 'name')->ignore($id)],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id', Rule::notIn([$id])],
            'code' => ['sometimes', 'nullable', 'string', 'max:32', Rule::unique('categories', 'code')->ignore($id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $category = $this->route('category');
            $parentId = (int) $this->input('parent_id');
            if (! $category instanceof Category || $parentId === 0) {
                return;
            }

            $visited = [];
            while ($parentId > 0 && ! isset($visited[$parentId])) {
                if ($parentId === $category->id) {
                    $validator->errors()->add('parent_id', 'Kategori tidak dapat menjadi anak dari dirinya sendiri atau turunannya.');

                    return;
                }

                $visited[$parentId] = true;
                $parentId = (int) (Category::query()->whereKey($parentId)->value('parent_id') ?? 0);
            }
        });
    }
}
