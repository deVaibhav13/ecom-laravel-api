<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// One row in the vendor's order list
class VendorOrderSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $first = $this->items->first();

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'subtotal' => $this->subtotal,
            'tracking_number' => $this->tracking_number,
            'order_number' => $this->order->order_number,
            'placed_at' => $this->order->placed_at,
            'payment_method' => $this->order->payment_method,
            'payment_status' => $this->order->payment_status->value,
            'customer_name' => $this->order->ship_name,
            'city' => $this->order->ship_city,
            'items_count' => $this->items_count,
            'first_item' => $first ? (new OrderItemResource($first))->resolve() : null,
        ];
    }
}
