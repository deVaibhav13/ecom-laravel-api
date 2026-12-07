<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(private ReviewService $reviews)
    {
    }

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'in:published,hidden'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $reviews = Review::with(['product', 'user'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->filled('rating'), fn ($q) => $q->where('rating', $request->integer('rating')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('title', 'like', "%{$s}%")->orWhere('comment', 'like', "%{$s}%");
            }))
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 100));

        return ReviewResource::collection($reviews);
    }

    // Hide a review (it leaves the public page and the product rating) or show it again
    public function updateStatus(Request $request, string $review)
    {
        $data = $request->validate([
            'status' => ['required', 'in:published,hidden'],
        ]);

        $item = Review::findOrFail($review);
        $item->update(['status' => $data['status']]);
        $this->reviews->refreshProduct($item->product_id);

        return new ReviewResource($item->load(['product', 'user']));
    }

    public function destroy(string $review): JsonResponse
    {
        $item = Review::findOrFail($review);
        $productId = $item->product_id;

        $item->delete();
        $this->reviews->refreshProduct($productId);

        return response()->json(['message' => 'Review deleted.']);
    }
}
