<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $author = $this->relationLoaded('user') ? $this->user : null;

        // Public name: first name and the first letter of the last name
        $authorName = 'Customer';
        if ($author) {
            $initial = $author->last_name ? ' ' . mb_substr($author->last_name, 0, 1) . '.' : '';
            $authorName = trim($author->first_name . $initial);
        }

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'rating' => $this->rating,
            'title' => $this->title,
            'comment' => $this->comment,
            'author_name' => $authorName,
            'verified_purchase' => $this->order_item_id !== null,
            'vendor_reply' => $this->vendor_reply
                ? ['text' => $this->vendor_reply, 'replied_at' => $this->vendor_replied_at]
                : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Logged-in screens only (a customer sees if the store hid their review)
            $this->mergeWhen($viewer !== null, [
                'status' => $this->status,
            ]),

            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'slug' => $this->product->slug,
                'image' => $this->product->images->first()?->url,
            ]),

            // Admin only: who wrote it
            $this->mergeWhen($viewer?->isSuperAdmin() && $author !== null, fn () => [
                'customer' => [
                    'id' => $author->id,
                    'name' => $author->full_name,
                    'email' => $author->email,
                ],
            ]),
        ];
    }
}
