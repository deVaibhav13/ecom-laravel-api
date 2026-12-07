<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    // Published reviews on this vendor's products only
    private function owned(Request $request)
    {
        $vendorId = $request->user()->id;

        return Review::where('status', Review::PUBLISHED)
            ->whereHas('product', fn ($q) => $q->withTrashed()->where('vendor_id', $vendorId));
    }

    public function index(Request $request)
    {
        $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $reviews = $this->owned($request)
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('rating'), fn ($q) => $q->where('rating', $request->integer('rating')))
            ->when($request->filled('replied'), fn ($q) => $request->boolean('replied')
                ? $q->whereNotNull('vendor_reply')
                : $q->whereNull('vendor_reply'))
            ->with(['product', 'user'])
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 50));

        return ReviewResource::collection($reviews);
    }

    public function reply(Request $request, string $review)
    {
        $data = $request->validate([
            'reply' => ['required', 'string', 'max:1000'],
        ]);

        $item = $this->owned($request)->findOrFail($review);

        $item->update([
            'vendor_reply' => $data['reply'],
            'vendor_replied_at' => now(),
        ]);

        return new ReviewResource($item->load(['product', 'user']));
    }

    public function removeReply(Request $request, string $review)
    {
        $item = $this->owned($request)->findOrFail($review);

        $item->update(['vendor_reply' => null, 'vendor_replied_at' => null]);

        return new ReviewResource($item->load(['product', 'user']));
    }
}
