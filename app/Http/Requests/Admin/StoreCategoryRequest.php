<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('categories', 'name')->where(
                    fn ($q) => $this->parent_id
                        ? $q->where('parent_id', $this->parent_id)
                        : $q->whereNull('parent_id')
                ),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:0,2147483647'],
        ];
    }
}
