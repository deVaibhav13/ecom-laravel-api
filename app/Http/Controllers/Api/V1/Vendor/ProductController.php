<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\StoreProductRequest;
use App\Http\Requests\Vendor\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    private function findOwned(Request $request, string $id): Product
    {
        // Other vendors' products return 404, so their existence is not leaked
        return Product::where('vendor_id', $request->user()->id)->findOrFail($id);
    }

    public function index(Request $request)
    {
        $products = Product::with('category')
            ->where('vendor_id', $request->user()->id)
            ->when($request->search, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->category_id))
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return ProductResource::collection($products);
    }

    private function options(array $data, Request $request, ?Product $item = null): array
    {
        if (! array_intersect(['variant_group', 'variant_color', 'variant_size', 'sku'], array_keys($data))) {
            return $data;
        }
        $group = array_key_exists('variant_group', $data) ? $data['variant_group'] : $item?->variant_group;
        $size = array_key_exists('variant_size', $data) ? $data['variant_size'] : $item?->variant_size;
        $color = array_key_exists('variant_color', $data) ? $data['variant_color'] : $item?->variant_color;
        $sku = array_key_exists('sku', $data) ? $data['sku'] : $item?->sku;
        if ($group !== null) {
            if (blank($sku) || (blank($size) && blank($color))) {
                throw ValidationException::withMessages(['variant_group' => 'Supply a SKU and a size or color.']);
            }
            if (Product::withTrashed()->where('vendor_id', $request->user()->id)->where('variant_group', $group)->where('variant_size', $size ?? '')->where('variant_color', $color ?? '')->when($item, fn ($q) => $q->whereKeyNot($item->id))->exists()) {
                throw ValidationException::withMessages(['variant_group' => 'This combination already exists.']);
            }
        }
        $data['variant_size'] = $group === null ? '' : ($size ?? '');
        $data['variant_color'] = $group === null ? '' : ($color ?? '');

        return $data;
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create([
            ...$this->options($request->validated(), $request),
            'vendor_id' => $request->user()->id,
            'status' => ProductStatus::Pending,
        ]);

        return (new ProductResource($product->load('category')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, string $product)
    {
        return new ProductResource($this->findOwned($request, $product)->load('category'));
    }

    public function update(UpdateProductRequest $request, string $product)
    {
        $item = $this->findOwned($request, $product);
        $data = $this->options($request->validated(), $request, $item);

        // Editing a rejected product sends it back for review
        if ($item->status === ProductStatus::Rejected) {
            $data['status'] = ProductStatus::Pending;
            $data['rejection_reason'] = null;
        }

        $item->update($data);

        return new ProductResource($item->load('category'));
    }

    public function destroy(Request $request, string $product): JsonResponse
    {
        $this->findOwned($request, $product)->delete();

        return response()->json(['message' => 'Product deleted.']);
    }
}
