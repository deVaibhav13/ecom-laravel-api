<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;

class CategoryController extends Controller
{
    // Public: nested tree of active categories
    public function index()
    {
        $categories = Category::active()
            ->whereNull('parent_id')
            ->with('activeChildrenRecursive')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }

    // Public: one category by slug, with its subcategories
    public function show(string $slug)
    {
        $category = Category::active()
            ->where('slug', $slug)
            ->with('activeChildrenRecursive')
            ->firstOrFail();

        return new CategoryResource($category);
    }
}
