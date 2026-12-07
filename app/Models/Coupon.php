<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    protected $fillable = [
        'code', 'description', 'type', 'value', 'min_order_amount', 'max_discount',
        'usage_limit', 'usage_limit_per_user', 'used_count',
        'starts_at', 'expires_at', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'usage_limit' => 'integer',
            'usage_limit_per_user' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    // active, inactive, scheduled, expired or exhausted
    protected function status(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->is_active) {
                return 'inactive';
            }

            if ($this->starts_at && $this->starts_at->isFuture()) {
                return 'scheduled';
            }

            if ($this->expires_at && $this->expires_at->isPast()) {
                return 'expired';
            }

            if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
                return 'exhausted';
            }

            return 'active';
        });
    }
}
