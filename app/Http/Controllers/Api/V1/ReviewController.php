<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Review\StoreReviewRequest;
use App\Http\Requests\Review\UpdateReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReviewController extends Controller
{
    public function __construct(private ReviewService $reviews)
    {
    }

    private function fail(string $field, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'errors' => [$field => [$message]],
        ], 422);
    }

    // Public: the reviews of one product, with the rating summary
    public function forProduct(Request $request, string $slug)
    {
        $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'sort' => ['nullable', 'in:recent,highest,lowest'],
        ]);

        $product = Product::visible()->where('slug', $slug)->firstOrFail();

        $query = Review::where('product_id', $product->id)
            ->where('status', Review::PUBLISHED)
            ->with('user')
            ->when($request->filled('rating'), fn ($q) => $q->where('rating', $request->integer('rating')));

        match ($request->input('sort', 'recent')) {
            'highest' => $query->orderByDesc('rating')->orderByDesc('id'),
            'lowest' => $query->orderBy('rating')->orderByDesc('id'),
            default => $query->orderByDesc('id'),
        };

        return ReviewResource::collection($query->paginate(min($request->integer('per_page', 10), 50)))
            ->additional(['summary' => $this->reviews->summary($product->id)]);
    }

    // Customer: products from delivered orders that are still waiting for a review
    public function eligible(Request $request): JsonResponse
    {
        $user = $request->user();
        $reviewed = Review::where('user_id', $user->id)->pluck('product_id');

        $items = OrderItem::whereNotNull('product_id')
            ->whereNotIn('product_id', $reviewed)
            ->whereHas('order', fn ($q) => $q->where('user_id', $user->id))
            ->whereHas('vendorOrder', fn ($q) => $q->where('status', 'delivered'))
            ->with(['product', 'vendorOrder'])
            ->orderByDesc('id')
            ->get()
            ->unique('product_id')
            ->take(50)
            ->values();

        $data = $items->map(fn (OrderItem $item) => [
            'product_id' => $item->product_id,
            'name' => $item->product_name,
            'slug' => $item->product?->slug,
            'image' => $item->image_path ? Storage::disk(config('media.disk'))->url($item->image_path) : null,
            'order_id' => $item->order_id,
            'order_item_id' => $item->id,
            'delivered_at' => $item->vendorOrder?->delivered_at,
        ]);

        return response()->json(['data' => $data]);
    }

    // Customer: my own reviews
    public function mine(Request $request)
    {
        $reviews = Review::where('user_id', $request->user()->id)
            ->with(['product', 'user'])
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 10), 50));

        return ReviewResource::collection($reviews);
    }

    public function store(StoreReviewRequest $request): JsonResponse
    {
        $user = $request->user();

        $product = Product::find($request->integer('product_id'));

        if (! $product) {
            return $this->fail('product_id', 'This product could not be found.');
        }

        $item = $this->reviews->eligibleItem($user, $product->id);

        if (! $item) {
            return $this->fail('product_id', 'You can review a product after it has been delivered to you.');
        }

        if (Review::where('user_id', $user->id)->where('product_id', $product->id)->exists()) {
            return $this->fail('product_id', 'You have already reviewed this product. You can edit your review.');
        }

        $review = Review::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'order_item_id' => $item->id,
            'rating' => $request->integer('rating'),
            'title' => $request->input('title'),
            'comment' => $request->input('comment'),
            'status' => Review::PUBLISHED,
        ]);

        $this->reviews->refreshProduct($product->id);

        return (new ReviewResource($review->load(['product', 'user'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateReviewRequest $request, string $review)
    {
        // Other customers' reviews return 404
        $item = Review::where('user_id', $request->user()->id)->findOrFail($review);

        $item->update($request->validated());
        $this->reviews->refreshProduct($item->product_id);

        return new ReviewResource($item->load(['product', 'user']));
    }

    public function destroy(Request $request, string $review): JsonResponse
    {
        $item = Review::where('user_id', $request->user()->id)->findOrFail($review);
        $productId = $item->product_id;

        $item->delete();
        $this->reviews->refreshProduct($productId);

        return response()->json(['message' => 'Review deleted.']);
    }
}
