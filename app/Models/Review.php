<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    public const PUBLISHED = 'published';
    public const HIDDEN = 'hidden';

    protected $fillable = [
        'product_id', 'user_id', 'order_item_id', 'rating', 'title', 'comment',
        'status', 'vendor_reply', 'vendor_replied_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'vendor_replied_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // withTrashed: a review stays readable after the product is deleted
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
