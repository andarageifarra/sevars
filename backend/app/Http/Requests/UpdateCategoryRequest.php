<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'code' => ['sometimes', 'nullable', 'string', 'max:32', Rule::unique('categories', 'code')->ignore($id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
