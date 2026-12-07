<?php

namespace App\Http\Resources;

use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WishlistItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $product = $this->product;

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'added_at' => $this->created_at,
            // false when the product was hidden or deleted after it was saved
            'available' => $product ? app(CartService::class)->isAvailable($product) : false,
            'product' => $product ? [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'image' => $product->images->first()?->url,
                'price' => $product->price,
                'compare_at_price' => $product->compare_at_price,
                'stock' => $product->stock,
                'in_stock' => $product->stock > 0,
                'rating_avg' => (float) $product->rating_avg,
                'rating_count' => (int) $product->rating_count,
            ] : null,
        ];
    }
}
