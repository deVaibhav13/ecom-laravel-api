<?php

namespace App\Http\Requests\Vendor;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $productId = $this->route('product');
        $product = Product::where('vendor_id', $this->user()->id)->find($productId);

        return [
            'variant_group' => ['nullable', 'required_with:variant_size,variant_color', 'string', 'max:80'],
            'variant_size' => ['nullable', 'string', 'max:40'],
            'variant_color' => ['nullable', 'string', 'max:40'],
            'category_id' => ['sometimes', 'required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'sku' => [
                'nullable', 'string', 'max:100',
                Rule::unique('products', 'sku')
                    ->where('vendor_id', $this->user()->id)
                    ->ignore($productId),
            ],
            'description' => ['nullable', 'string', 'max:10000'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:99999999.99'],
            'compare_at_price' => [
                'nullable', 'numeric', 'max:99999999.99',
                function ($attribute, $value, $fail) use ($product) {
                    $price = $this->has('price') ? $this->input('price') : $product?->price;
                    if ($value !== null && is_numeric($price) && (float) $value < (float) $price) {
                        $fail('The compare at price must be greater than or equal to the price.');
                    }
                },
            ],
            'stock' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
