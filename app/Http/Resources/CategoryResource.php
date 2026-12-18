<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'image' => $this->image,
            'is_active' => $this->is_active,
            'is_visible' => $this->resource->isVisible(),
            'sort_order' => $this->sort_order,
            'parent' => new CategoryResource($this->whenLoaded('parent')),
            'children' => $this->when(
                $this->relationLoaded('activeChildrenRecursive'),
                fn () => CategoryResource::collection($this->activeChildrenRecursive)
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
