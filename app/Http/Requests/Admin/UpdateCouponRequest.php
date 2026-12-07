<?php

namespace App\Http\Requests\Admin;

use App\Models\Coupon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCouponRequest extends FormRequest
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
        $id = $this->route('coupon');
        $current = Coupon::find($id);
        $type = $this->input('type', $current?->type);

        return [
            'code' => ['sometimes', 'required', 'string', 'max:50', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'type' => ['sometimes', 'required', 'in:percent,fixed'],
            'value' => [
                'sometimes', 'required', 'numeric', 'gt:0', 'max:99999999.99',
                function ($attribute, $value, $fail) use ($type) {
                    if ($type === 'percent' && (float) $value > 100) {
                        $fail('A percentage coupon cannot be more than 100.');
                    }
                },
            ],
            'min_order_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'max_discount' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:99999999.99'],
            'usage_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'usage_limit_per_user' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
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
