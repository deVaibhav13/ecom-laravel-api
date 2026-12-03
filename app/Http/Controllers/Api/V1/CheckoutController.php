<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function __construct(private CartService $cart, private OrderService $orders)
    {
    }

    // Everything the checkout page needs in one call
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->validate(['address_id' => ['nullable', 'integer']]);

        if ($request->filled('address_id')) {
            $address = Address::where('user_id', $user->id)->findOrFail($request->integer('address_id'));
        } else {
            $address = Address::where('user_id', $user->id)->where('is_default', true)->first();
        }

        $cart = $this->cart->present($user);
        $totals = $this->orders->totals($this->orders->toCents($cart['summary']['subtotal']));

        return response()->json([
            'data' => [
                'cart' => $cart,
                'address' => $address ? (new AddressResource($address))->resolve() : null,
                'totals' => $this->orders->formatTotals($totals),
                'currency' => config('shop.currency'),
                'payment_methods' => ['cod'],
                'can_place_order' => $cart['summary']['can_checkout'] && $address !== null,
            ],
        ]);
    }
}
