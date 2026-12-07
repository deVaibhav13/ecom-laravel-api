<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number', 'user_id', 'status', 'payment_method', 'payment_status',
        'subtotal', 'discount_total', 'shipping_total', 'tax_total', 'grand_total',
        'coupon_id', 'coupon_code', 'coupon_type', 'coupon_value', 'coupon_max_discount',
        'ship_name', 'ship_phone', 'ship_address_line1', 'ship_address_line2',
        'ship_landmark', 'ship_city', 'ship_state', 'ship_postal_code', 'ship_country',
        'notes', 'placed_at', 'paid_at', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'shipping_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'coupon_value' => 'decimal:2',
            'coupon_max_discount' => 'decimal:2',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vendorOrders(): HasMany
    {
        return $this->hasMany(VendorOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    // The customer-facing status is worked out from the vendor orders
    public function refreshStatus(): void
    {
        $statuses = $this->vendorOrders()->get()->map(fn ($vendorOrder) => $vendorOrder->status);
        $active = $statuses->reject(fn ($status) => $status === OrderStatus::Cancelled);

        $status = match (true) {
            $statuses->isEmpty() => $this->status,
            $active->isEmpty() => OrderStatus::Cancelled,
            $active->every(fn ($s) => $s === OrderStatus::Delivered) => OrderStatus::Delivered,
            $active->contains(fn ($s) => in_array($s, [OrderStatus::Shipped, OrderStatus::Delivered], true)) => OrderStatus::Shipped,
            $active->contains(fn ($s) => $s === OrderStatus::Confirmed) => OrderStatus::Confirmed,
            default => OrderStatus::Pending,
        };

        if ($status !== $this->status) {
            $this->update(['status' => $status]);
        }
    }
}
