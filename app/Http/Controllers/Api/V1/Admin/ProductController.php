<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $products = Product::with(['category', 'vendor.vendorProfile'])
            ->when($request->search, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->filled('vendor_id'), fn ($q) => $q->where('vendor_id', $request->vendor_id))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->category_id))
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return ProductResource::collection($products);
    }

    public function show(string $product)
    {
        return new ProductResource(
            Product::with(['category', 'vendor.vendorProfile'])->findOrFail($product)
        );
    }

    public function approve(string $product)
    {
        $item = Product::findOrFail($product);
        $item->update(['status' => ProductStatus::Active, 'rejection_reason' => null]);

        return new ProductResource($item->load(['category', 'vendor.vendorProfile']));
    }

    public function reject(RejectProductRequest $request, string $product)
    {
        $item = Product::findOrFail($product);
        $item->update([
            'status' => ProductStatus::Rejected,
            'rejection_reason' => $request->reason,
        ]);

        return new ProductResource($item->load(['category', 'vendor.vendorProfile']));
    }
}
