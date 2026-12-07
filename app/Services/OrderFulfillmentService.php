<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\VendorOrder;
use App\Notifications\OrderPartUpdatedNotification;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Moves one vendor's part of an order through its life:
// pending -> confirmed -> shipped -> delivered (or cancelled before it ships)
class OrderFulfillmentService
{
    public function __construct(private OrderService $orders, private CouponService $coupons)
    {
    }

    public static function allowedNext(OrderStatus $from): array
    {
        return match ($from) {
            OrderStatus::Pending => ['confirmed', 'cancelled'],
            OrderStatus::Confirmed => ['shipped', 'cancelled'],
            OrderStatus::Shipped => ['delivered'],
            default => [],
        };
    }

    public function update(VendorOrder $vendorOrder, OrderStatus $to, array $data = []): VendorOrder
    {
        DB::transaction(function () use ($vendorOrder, $to, $data) {
            $part = VendorOrder::lockForUpdate()->findOrFail($vendorOrder->id);
            $from = $part->status;

            if (! in_array($to->value, self::allowedNext($from), true)) {
                throw ValidationException::withMessages([
                    'status' => ['The status cannot be changed from ' . $from->value . ' to ' . $to->value . '.'],
                ]);
            }

            $fields = ['status' => $to];

            if ($to === OrderStatus::Confirmed) {
                $fields['confirmed_at'] = now();
            } elseif ($to === OrderStatus::Shipped) {
                $fields['shipped_at'] = now();
                $fields['tracking_number'] = $data['tracking_number'] ?? null;
                $fields['carrier'] = $data['carrier'] ?? null;
            } elseif ($to === OrderStatus::Delivered) {
                $fields['delivered_at'] = now();
            } elseif ($to === OrderStatus::Cancelled) {
                $fields['cancelled_at'] = now();
                $fields['cancel_reason'] = $data['reason'] ?? null;
                $this->restock($part);
            }

            $part->update($fields);

            $order = Order::lockForUpdate()->findOrFail($part->order_id);

            if ($to === OrderStatus::Cancelled) {
                $this->recalculateTotals($order);
            }

            $order->refreshStatus();

            // A fully cancelled order gives its coupon use back
            if ($order->status === OrderStatus::Cancelled) {
                $this->coupons->release($order);
            }

            if ($order->status === OrderStatus::Cancelled && ! $order->cancelled_at) {
                $order->update([
                    'cancelled_at' => now(),
                    'cancel_reason' => $data['reason'] ?? 'Cancelled by the seller.',
                ]);
            }
        });

        $fresh = $vendorOrder->fresh(['order', 'items']);

        // Tell the customer. A mail problem never undoes the status change.
        $customer = $fresh->order->user;
        if ($customer) {
            Notifier::send($customer, new OrderPartUpdatedNotification($fresh, $to->value));
        }

        return $fresh;
    }

    // Give the stock of a cancelled part back to the products
    private function restock(VendorOrder $part): void
    {
        foreach ($part->items()->get() as $item) {
            if ($item->product_id) {
                Product::withTrashed()->where('id', $item->product_id)->increment('stock', $item->quantity);
            }
        }
    }

    // The customer only pays for the parts that are still going ahead
    private function recalculateTotals(Order $order): void
    {
        $remaining = $order->vendorOrders()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->get();

        if ($remaining->isEmpty()) {
            return;
        }

        $subtotalCents = $remaining->sum(fn ($part) => $this->orders->toCents($part->subtotal));
        // The discount is worked out again on what is left (percentage coupons shrink, fixed ones are capped)
        $discount = 0;

        if ($order->coupon_code) {
            $discount = $this->coupons->discountFor(
                (string) $order->coupon_type,
                $order->coupon_value ?? 0,
                $order->coupon_max_discount,
                $subtotalCents
            );
        }

        $totals = $this->orders->totals($subtotalCents, $discount);

        $order->update([
            'subtotal' => $this->orders->money($totals['subtotal']),
            'discount_total' => $this->orders->money($totals['discount']),
            'shipping_total' => $this->orders->money($totals['shipping']),
            'tax_total' => $this->orders->money($totals['tax']),
            'grand_total' => $this->orders->money($totals['grand']),
        ]);
    }
}
