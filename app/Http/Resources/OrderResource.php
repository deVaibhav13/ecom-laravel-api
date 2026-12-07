<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status->value,
            'currency' => config('shop.currency'),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'coupon_code' => $this->coupon_code,
            'shipping_total' => $this->shipping_total,
            'tax_total' => $this->tax_total,
            'grand_total' => $this->grand_total,
            'shipping_address' => [
                'full_name' => $this->ship_name,
                'phone' => $this->ship_phone,
                'address_line1' => $this->ship_address_line1,
                'address_line2' => $this->ship_address_line2,
                'landmark' => $this->ship_landmark,
                'city' => $this->ship_city,
                'state' => $this->ship_state,
                'postal_code' => $this->ship_postal_code,
                'country' => $this->ship_country,
            ],
            'notes' => $this->notes,
            'can_cancel' => $this->status === OrderStatus::Pending,
            'placed_at' => $this->placed_at,
            'paid_at' => $this->paid_at,
            'cancelled_at' => $this->cancelled_at,
            'cancel_reason' => $this->cancel_reason,

            // Admin screens: who placed the order
            'customer' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->full_name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ]),

            // Order list: a short preview
            'items_count' => $this->whenCounted('items'),
            'first_item' => $this->whenLoaded('items', function () {
                $first = $this->items->first();

                return $first ? (new OrderItemResource($first))->resolve() : null;
            }),

            // Order detail: items grouped by vendor
            'vendor_orders' => VendorOrderResource::collection($this->whenLoaded('vendorOrders')),
        ];
    }
}
