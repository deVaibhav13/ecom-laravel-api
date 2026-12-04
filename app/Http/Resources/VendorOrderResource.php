<?php

namespace App\Http\Resources;

use App\Services\OrderFulfillmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VendorOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isStaff = $user !== null && ! $user->isCustomer();

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'subtotal' => $this->subtotal,
            'tracking_number' => $this->tracking_number,
            'carrier' => $this->carrier,
            'confirmed_at' => $this->confirmed_at,
            'shipped_at' => $this->shipped_at,
            'delivered_at' => $this->delivered_at,
            'cancelled_at' => $this->cancelled_at,
            'cancel_reason' => $this->cancel_reason,

            // For vendor and admin screens: which buttons to show
            $this->mergeWhen($isStaff, [
                'allowed_next_statuses' => OrderFulfillmentService::allowedNext($this->status),
            ]),

            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'business_name' => $this->vendor->vendorProfile?->business_name,
            ]),

            // Shown to the vendor: where to send the parcel
            'order' => $this->whenLoaded('order', fn () => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'placed_at' => $this->order->placed_at,
                'payment_method' => $this->order->payment_method,
                'payment_status' => $this->order->payment_status->value,
                'notes' => $this->order->notes,
                'shipping_address' => [
                    'full_name' => $this->order->ship_name,
                    'phone' => $this->order->ship_phone,
                    'address_line1' => $this->order->ship_address_line1,
                    'address_line2' => $this->order->ship_address_line2,
                    'landmark' => $this->order->ship_landmark,
                    'city' => $this->order->ship_city,
                    'state' => $this->order->ship_state,
                    'postal_code' => $this->order->ship_postal_code,
                    'country' => $this->order->ship_country,
                ],
            ]),

            'items' => OrderItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
