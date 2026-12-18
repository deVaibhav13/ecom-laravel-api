<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Enums\VendorStatus;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;

class CartService
{
    public const MAX_LINES = 50;

    public const MAX_QUANTITY = 100;

    // Can customers buy this product right now?
    public function isAvailable(Product $product): bool
    {
        return ! $product->trashed()
            && $product->status === ProductStatus::Active
            && (bool) $product->is_active
            && (bool) $product->category?->isVisible()
            && (bool) $product->vendor?->is_active
            && $product->vendor?->vendorProfile?->status === VendorStatus::Approved;
    }

    // null when the quantity is fine, otherwise a message for the customer
    public function stockError(Product $product, int $quantity): ?string
    {
        if ($quantity > self::MAX_QUANTITY) {
            return 'You can add at most '.self::MAX_QUANTITY.' units of one product.';
        }

        if ($product->stock <= 0) {
            return 'This product is out of stock.';
        }

        if ($quantity > $product->stock) {
            return 'Only '.$product->stock.' unit(s) of this product are in stock.';
        }

        return null;
    }

    private function issueFor(Product $product, int $quantity): ?string
    {
        if (! $this->isAvailable($product)) {
            return 'unavailable';
        }

        if ($product->stock <= 0) {
            return 'out_of_stock';
        }

        if ($quantity > $product->stock) {
            return 'insufficient_stock';
        }

        return null;
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    // The whole cart in the shape the API returns
    public function present(User $user): array
    {
        $items = CartItem::where('user_id', $user->id)
            ->with(['product.category', 'product.vendor.vendorProfile'])
            ->orderBy('id')
            ->get();

        $lines = [];
        $subtotal = 0;
        $totalQuantity = 0;
        $hasIssues = false;

        foreach ($items as $item) {
            $product = $item->product;

            if (! $product) {
                $item->delete();

                continue;
            }

            $issue = $this->issueFor($product, $item->quantity);
            $unitCents = (int) round(((float) $product->price) * 100);
            $lineCents = $unitCents * $item->quantity;

            $totalQuantity += $item->quantity;

            if ($issue === null) {
                $subtotal += $lineCents;
            } else {
                $hasIssues = true;
            }

            $lines[] = [
                'id' => $item->id,
                'product_id' => $product->id,
                'quantity' => $item->quantity,
                'variant' => $product->variantLabel(), 'unit_price' => $this->money($unitCents),
                'line_total' => $this->money($lineCents),
                'issue' => $issue,
                'product' => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'image' => $product->images->first()?->url,
                    'price' => $product->price,
                    'compare_at_price' => $product->compare_at_price,
                    'stock' => $product->stock,
                    'in_stock' => $product->stock > 0,
                    'vendor' => [
                        'id' => $product->vendor?->id,
                        'business_name' => $product->vendor?->vendorProfile?->business_name,
                    ],
                ],
            ];
        }

        return [
            'items' => $lines,
            'summary' => [
                'items_count' => count($lines),
                'total_quantity' => $totalQuantity,
                'subtotal' => $this->money($subtotal),
                'has_issues' => $hasIssues,
                'can_checkout' => count($lines) > 0 && ! $hasIssues,
            ],
        ];
    }
}
