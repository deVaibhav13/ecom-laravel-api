<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use App\Services\CartService;
use App\Services\CouponService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function __construct(
        private CartService $cart,
        private OrderService $orders,
        private CouponService $coupons
    ) {
    }

    // Everything the checkout page needs in one call
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'address_id' => ['nullable', 'integer'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ]);

        if ($request->filled('address_id')) {
            $address = Address::where('user_id', $user->id)->findOrFail($request->integer('address_id'));
        } else {
            $address = Address::where('user_id', $user->id)->where('is_default', true)->first();
        }

        $cart = $this->cart->present($user);
        $subtotal = $this->orders->toCents($cart['summary']['subtotal']);

        // A wrong or unusable code is a 422 on coupon_code, so the page can show the reason
        $coupon = null;
        $discount = 0;

        if ($request->filled('coupon_code') && $subtotal > 0) {
            $result = $this->coupons->validate($request->input('coupon_code'), $user, $subtotal);
            $coupon = $result['coupon'];
            $discount = $result['discount'];
        }

        $totals = $this->orders->totals($subtotal, $discount);

        return response()->json([
            'data' => [
                'cart' => $cart,
                'address' => $address ? (new AddressResource($address))->resolve() : null,
                'coupon' => $coupon ? [
                    'code' => $coupon->code,
                    'description' => $coupon->description,
                    'type' => $coupon->type,
                    'value' => $coupon->value,
                ] : null,
                'totals' => $this->orders->formatTotals($totals),
                'currency' => config('shop.currency'),
                'payment_methods' => ['cod'],
                'can_place_order' => $cart['summary']['can_checkout'] && $address !== null,
            ],
        ]);
    }
}
