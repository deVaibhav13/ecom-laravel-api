<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Enums\VendorStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    use SoftDeletes;

    protected $with = ['images'];

    protected $fillable = [
        'variant_group', 'variant_size', 'variant_color', 'vendor_id', 'category_id', 'name', 'sku', 'description',
        'price', 'compare_at_price', 'stock', 'status',
        'rejection_reason', 'is_active',
    ];

    protected $attributes = [
        'stock' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Slug is created once and stays stable, so product URLs do not break on rename.
        static::creating(function (Product $product) {
            $product->slug = static::uniqueSlug($product->name);
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $i = 2;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function variantLabel(): ?string
    {
        return $this->variant_group === null ? null : trim($this->variant_size.' '.$this->variant_color);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    // Primary image first, then by sort order
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    // Products customers are allowed to see
    public function scopeVisible($query)
    {
        return $query
            ->where('status', ProductStatus::Active->value)
            ->where('is_active', true)
            ->whereIntegerInRaw('products.category_id', Category::visibleIds())
            ->whereHas('vendor', fn ($q) => $q
                ->where('is_active', true)
                ->whereHas('vendorProfile', fn ($p) => $p->where('status', VendorStatus::Approved->value)));
    }
}
