<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $category = $this->route('category');
        $parentId = $this->has('parent_id') ? $this->parent_id : $category->parent_id;

        return [
            'parent_id' => [
                'nullable', 'integer', 'exists:categories,id',
                function ($attribute, $value, $fail) use ($category) {
                    if ($value && ((int) $value === $category->id
                        || in_array((int) $value, $category->descendantIds(), true))) {
                        $fail('A category cannot be its own parent or a child of its own subcategory.');
                    }
                },
            ],
            'name' => [
                'sometimes', 'required', 'string', 'max:150',
                Rule::unique('categories', 'name')
                    ->where(fn ($q) => $parentId
                        ? $q->where('parent_id', $parentId)
                        : $q->whereNull('parent_id'))
                    ->ignore($category->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:0,2147483647'],
        ];
    }
}
