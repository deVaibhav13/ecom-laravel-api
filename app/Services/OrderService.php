<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Address;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private CartService $cart)
    {
    }

    public function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public function toCents(string|float|int $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    // Shipping and tax come from config/shop.php (.env). All amounts are in cents here.
    public function totals(int $subtotalCents): array
    {
        $shipping = $this->toCents(config('shop.shipping_flat', 0));

        $freeAbove = config('shop.free_shipping_above');
        if ($freeAbove !== null && $freeAbove !== '' && $subtotalCents >= $this->toCents($freeAbove)) {
            $shipping = 0;
        }

        $tax = (int) round($subtotalCents * ((float) config('shop.tax_percent', 0)) / 100);

        return [
            'subtotal' => $subtotalCents,
            'shipping' => $shipping,
            'tax' => $tax,
            'grand' => $subtotalCents + $shipping + $tax,
        ];
    }

    public function formatTotals(array $totals): array
    {
        return [
            'subtotal' => $this->money($totals['subtotal']),
            'shipping_total' => $this->money($totals['shipping']),
            'tax_total' => $this->money($totals['tax']),
            'grand_total' => $this->money($totals['grand']),
        ];
    }

    public function place(User $user, Address $address, string $paymentMethod, ?string $notes): Order
    {
        return DB::transaction(function () use ($user, $address, $paymentMethod, $notes) {
            $cartItems = CartItem::where('user_id', $user->id)->orderBy('id')->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages(['cart' => ['Your cart is empty.']]);
            }

            // Lock the product rows so two customers cannot buy the last unit at the same time
            $products = Product::whereIn('id', $cartItems->pluck('product_id'))
                ->lockForUpdate()
                ->get()
                ->load(['category', 'vendor.vendorProfile'])
                ->keyBy('id');

            $problems = [];

            foreach ($cartItems as $cartItem) {
                $product = $products->get($cartItem->product_id);

                if (! $product || ! $this->cart->isAvailable($product)) {
                    $problems[] = ($product ? $product->name : 'A product in your cart') . ' is no longer available.';
                } elseif ($product->stock <= 0) {
                    $problems[] = $product->name . ' is out of stock.';
                } elseif ($product->stock < $cartItem->quantity) {
                    $problems[] = 'Only ' . $product->stock . ' unit(s) of ' . $product->name . ' are in stock.';
                }
            }

            if ($problems) {
                throw ValidationException::withMessages(['cart' => $problems]);
            }

            $subtotal = 0;
            $byVendor = [];

            foreach ($cartItems as $cartItem) {
                $product = $products[$cartItem->product_id];
                $unit = $this->toCents($product->price);
                $line = $unit * $cartItem->quantity;

                $subtotal += $line;
                $byVendor[$product->vendor_id][] = [$product, $cartItem->quantity, $unit, $line];
            }

            $totals = $this->totals($subtotal);

            $order = Order::create([
                'user_id' => $user->id,
                'status' => OrderStatus::Pending,
                'payment_method' => $paymentMethod,
                'payment_status' => PaymentStatus::Pending,
                'subtotal' => $this->money($totals['subtotal']),
                'shipping_total' => $this->money($totals['shipping']),
                'tax_total' => $this->money($totals['tax']),
                'grand_total' => $this->money($totals['grand']),
                'ship_name' => $address->full_name,
                'ship_phone' => $address->phone,
                'ship_address_line1' => $address->address_line1,
                'ship_address_line2' => $address->address_line2,
                'ship_landmark' => $address->landmark,
                'ship_city' => $address->city,
                'ship_state' => $address->state,
                'ship_postal_code' => $address->postal_code,
                'ship_country' => $address->country,
                'notes' => $notes,
                'placed_at' => now(),
            ]);

            $order->update([
                'order_number' => sprintf('ORD%s%05d', now()->format('ymd'), $order->id),
            ]);

            foreach ($byVendor as $vendorId => $lines) {
                $vendorSubtotal = array_sum(array_column($lines, 3));

                $vendorOrder = $order->vendorOrders()->create([
                    'vendor_id' => $vendorId,
                    'status' => OrderStatus::Pending,
                    'subtotal' => $this->money($vendorSubtotal),
                ]);

                foreach ($lines as [$product, $quantity, $unit, $line]) {
                    $vendorOrder->items()->create([
                        'order_id' => $order->id,
                        'vendor_id' => $vendorId,
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'product_sku' => $product->sku,
                        'image_path' => $product->images->first()?->path,
                        'unit_price' => $this->money($unit),
                        'quantity' => $quantity,
                        'line_total' => $this->money($line),
                    ]);

                    $product->decrement('stock', $quantity);
                }
            }

            CartItem::where('user_id', $user->id)->delete();

            return $order->load(['vendorOrders.vendor.vendorProfile', 'vendorOrders.items']);
        });
    }

    // A customer can cancel only while no vendor has started working on the order
    public function cancel(Order $order, ?string $reason): Order
    {
        return DB::transaction(function () use ($order, $reason) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->status !== OrderStatus::Pending) {
                throw ValidationException::withMessages([
                    'order' => ['This order can no longer be cancelled.'],
                ]);
            }

            // Parts that a vendor already cancelled had their stock returned at that time
            $openParts = $order->vendorOrders()
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->with('items')
                ->get();

            foreach ($openParts as $part) {
                foreach ($part->items as $item) {
                    if ($item->product_id) {
                        Product::withTrashed()->where('id', $item->product_id)->increment('stock', $item->quantity);
                    }
                }

                $part->update([
                    'status' => OrderStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancel_reason' => $reason,
                ]);
            }

            $order->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $order->load(['vendorOrders.vendor.vendorProfile', 'vendorOrders.items']);
        });
    }
}
