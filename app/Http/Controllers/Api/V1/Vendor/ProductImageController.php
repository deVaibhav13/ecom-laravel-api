<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\StoreProductImagesRequest;
use App\Http\Resources\ProductImageResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductImageController extends Controller
{
    private const MAX_IMAGES = 8;

    public function __construct(private ProductImageStorage $storage) {}

    private function ownedProduct(Request $request, string $product, bool $lock = true): Product
    {
        return Product::without('images')->where('vendor_id', $request->user()->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($product);
    }

    public function store(StoreProductImagesRequest $request, string $product): JsonResponse
    {
        $this->ownedProduct($request, $product, false);
        $encoded = [];
        foreach ($request->file('images') as $file) {
            $encoded[] = $this->storage->encode($file->get());
        }

        return DB::transaction(function () use ($request, $product, $encoded) {
            $item = $this->ownedProduct($request, $product);
            $existing = $item->images;
            if ($existing->count() + count($encoded) > self::MAX_IMAGES) {
                throw ValidationException::withMessages(['images' => 'A product can have at most 8 images.']);
            }
            $order = (int) $existing->max('sort_order');
            $hasPrimary = $existing->contains('is_primary', true);
            $created = [];
            foreach ($encoded as $bytes) {
                $created[] = $item->images()->create(['path' => $this->storage->store($bytes), 'is_primary' => ! $hasPrimary, 'sort_order' => ++$order]);
                $hasPrimary = true;
            }

            return ProductImageResource::collection(collect($created))->response()->setStatusCode(201);
        });
    }

    public function setPrimary(Request $request, string $product, string $image): ProductImageResource
    {
        return DB::transaction(function () use ($request, $product, $image) {
            $item = $this->ownedProduct($request, $product);
            $target = $item->images()->findOrFail($image);
            if (! $target->is_primary) {
                ProductImage::where('product_id', $item->id)->update(['is_primary' => false]);
                $target->update(['is_primary' => true]);
            }

            return new ProductImageResource($target);
        });
    }

    public function destroy(Request $request, string $product, string $image): JsonResponse
    {
        return DB::transaction(function () use ($request, $product, $image) {
            $item = $this->ownedProduct($request, $product);
            $target = $item->images()->findOrFail($image);
            $target->delete();
            if ($target->is_primary) {
                $item->images()->first()?->update(['is_primary' => true]);
            }
            $this->storage->removeIfUnused($target->path);

            return response()->json(['message' => 'Image deleted.']);
        });
    }
}
