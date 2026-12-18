<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::visible()->with(['category', 'vendor.vendorProfile']);

        // Category slug also includes all of its subcategories
        if ($request->filled('category')) {
            $category = Category::active()->where('slug', $request->category)->first();
            $ids = $category ? array_merge([$category->id], $category->descendantIds()) : [];
            $query->whereIn('category_id', $ids);
        }

        $query
            ->when($request->search, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->when($request->filled('vendor_id'), fn ($q) => $q->where('vendor_id', $request->vendor_id))
            ->when(is_numeric($request->min_price), fn ($q) => $q->where('price', '>=', $request->min_price))
            ->when(is_numeric($request->max_price), fn ($q) => $q->where('price', '<=', $request->max_price))
            ->when(is_numeric($request->min_rating), fn ($q) => $q->where('rating_avg', '>=', $request->min_rating));

        match ($request->sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'name' => $query->orderBy('name'),
            'rating' => $query->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            default => $query->latest(),
        };

        return ProductResource::collection(
            $query->paginate(min($request->integer('per_page', 12), 50))
        );
    }

    public function show(string $slug)
    {
        $product = Product::visible()
            ->with(['category', 'vendor.vendorProfile'])
            ->where('slug', $slug)
            ->firstOrFail();

        if ($product->variant_group !== null) {
            $product->setRelation('variants', Product::visible()->where('vendor_id', $product->vendor_id)->where('variant_group', $product->variant_group)->orderBy('id')->get());
        }

        return new ProductResource($product);
    }
}
