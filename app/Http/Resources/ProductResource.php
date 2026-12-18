<?php

namespace App\Http\Resources;

use App\Support\ArrivalWindow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $images = $this->relationLoaded('images') ? $this->images : collect();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_new' => ArrivalWindow::current($request)->includes($this->created_at),
            'variant_group' => $this->variant_group, 'variant_size' => $this->variant_size, 'variant_color' => $this->variant_color,
            'variants' => $this->whenLoaded('variants', fn () => self::collection($this->variants)),
            'slug' => $this->slug,
            'description' => $this->description,
            'price' => $this->price,
            'compare_at_price' => $this->compare_at_price,
            'stock' => $this->stock,
            'in_stock' => $this->stock > 0,
            // Reviews: average of the published reviews, and how many there are
            'rating_avg' => (float) $this->rating_avg,
            'rating_count' => (int) $this->rating_count,
            // Main image URL for cards and lists (null if the product has no images)
            'image' => $images->first()?->url,
            'images' => ProductImageResource::collection($images),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ]),
            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'business_name' => $this->vendor->vendorProfile?->business_name,
            ]),

            // Only for logged-in vendor/admin (not on public routes)
            $this->mergeWhen($request->user()?->isSuperAdmin() || ($request->user()?->isVendor() && $request->user()->id === $this->vendor_id), [
                'sku' => $this->sku,
                'status' => $this->status->value,
                'rejection_reason' => $this->rejection_reason,
                'is_active' => $this->is_active,
                'vendor_id' => $this->vendor_id,
                'category_id' => $this->category_id,
            ]),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
