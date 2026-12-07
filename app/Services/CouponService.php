<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

class CouponService
{
    public function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    private function toCents(string|float|int $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['coupon_code' => [$message]]);
    }

    // Checks a code for this customer and cart. Returns the coupon and the discount in cents.
    public function validate(string $code, User $user, int $subtotalCents, bool $lock = false): array
    {
        $query = Coupon::where('code', $this->normalize($code));

        if ($lock) {
            $query->lockForUpdate();
        }

        $coupon = $query->first();

        if (! $coupon || ! $coupon->is_active) {
            $this->fail('This coupon code is not valid.');
        }

        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            $this->fail('This coupon is not active yet.');
        }

        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            $this->fail('This coupon has expired.');
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            $this->fail('This coupon has been fully used.');
        }

        if ($coupon->usage_limit_per_user !== null) {
            $used = CouponUsage::where('coupon_id', $coupon->id)->where('user_id', $user->id)->count();

            if ($used >= $coupon->usage_limit_per_user) {
                $this->fail('You have already used this coupon.');
            }
        }

        if ($coupon->min_order_amount !== null && $subtotalCents < $this->toCents($coupon->min_order_amount)) {
            $this->fail('Add items worth at least ' . Money::format($coupon->min_order_amount) . ' to use this coupon.');
        }

        return [
            'coupon' => $coupon,
            'discount' => $this->discountFor($coupon->type, $coupon->value, $coupon->max_discount, $subtotalCents),
        ];
    }

    // Used at checkout, and again when part of an order is cancelled
    public function discountFor(string $type, string|float $value, string|float|null $maxDiscount, int $subtotalCents): int
    {
        if ($type === 'percent') {
            $discount = (int) round($subtotalCents * ((float) $value) / 100);

            if ($maxDiscount !== null) {
                $discount = min($discount, $this->toCents($maxDiscount));
            }
        } else {
            $discount = $this->toCents($value);
        }

        return max(0, min($discount, $subtotalCents));
    }

    // An order that is fully cancelled gives its coupon use back
    public function release(Order $order): void
    {
        if (! $order->coupon_id) {
            return;
        }

        $usage = CouponUsage::where('order_id', $order->id)->first();

        if (! $usage) {
            return;
        }

        $usage->delete();

        Coupon::where('id', $order->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
    }
}
