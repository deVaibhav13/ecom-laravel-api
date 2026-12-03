<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\StoreProductImagesRequest;
use App\Http\Resources\ProductImageResource;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductImageController extends Controller
{
    private const MAX_IMAGES = 8;

    private function ownedProduct(Request $request, string $product): Product
    {
        // Other vendors' products return 404
        return Product::where('vendor_id', $request->user()->id)->findOrFail($product);
    }

    public function store(StoreProductImagesRequest $request, string $product): JsonResponse
    {
        $item = $this->ownedProduct($request, $product);
        $files = $request->file('images');

        $existing = ProductImage::where('product_id', $item->id)->count();

        if ($existing + count($files) > self::MAX_IMAGES) {
            $message = 'A product can have at most ' . self::MAX_IMAGES . ' images. This product already has ' . $existing . '.';

            return response()->json([
                'message' => $message,
                'errors' => ['images' => [$message]],
            ], 422);
        }

        $disk = config('media.disk');
        $hasPrimary = ProductImage::where('product_id', $item->id)->where('is_primary', true)->exists();
        $order = (int) ProductImage::where('product_id', $item->id)->max('sort_order');
        $created = [];

        foreach ($files as $file) {
            $path = $file->store("products/{$item->id}", $disk);

            $created[] = ProductImage::create([
                'product_id' => $item->id,
                'path' => $path,
                'is_primary' => ! $hasPrimary,
                'sort_order' => ++$order,
            ]);

            $hasPrimary = true;
        }

        return ProductImageResource::collection(collect($created))
            ->response()
            ->setStatusCode(201);
    }

    public function setPrimary(Request $request, string $product, string $image): ProductImageResource
    {
        $item = $this->ownedProduct($request, $product);
        $target = ProductImage::where('product_id', $item->id)->findOrFail($image);

        DB::transaction(function () use ($item, $target) {
            ProductImage::where('product_id', $item->id)->update(['is_primary' => false]);
            $target->update(['is_primary' => true]);
        });

        return new ProductImageResource($target->fresh());
    }

    public function destroy(Request $request, string $product, string $image): JsonResponse
    {
        $item = $this->ownedProduct($request, $product);
        $target = ProductImage::where('product_id', $item->id)->findOrFail($image);

        $wasPrimary = $target->is_primary;

        Storage::disk(config('media.disk'))->delete($target->path);
        $target->delete();

        // Promote the next image so the product always has a primary one
        if ($wasPrimary) {
            ProductImage::where('product_id', $item->id)
                ->orderBy('sort_order')->orderBy('id')
                ->first()?->update(['is_primary' => true]);
        }

        return response()->json(['message' => 'Image deleted.']);
    }
}