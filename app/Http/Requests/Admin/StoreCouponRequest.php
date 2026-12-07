<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->code)) {
            $this->merge(['code' => strtoupper(trim($this->code))]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9_-]+$/', 'unique:coupons,code'],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => [
                'required', 'numeric', 'gt:0', 'max:99999999.99',
                function ($attribute, $value, $fail) {
                    if ($this->input('type') === 'percent' && (float) $value > 100) {
                        $fail('A percentage coupon cannot be more than 100.');
                    }
                },
            ],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'max_discount' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_user' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'The code may contain only letters, numbers, dashes and underscores.',
        ];
    }
}
