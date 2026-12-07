<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\WishlistItemResource;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\WishlistItem;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    private const MAX_ITEMS = 200;

    public function __construct(private CartService $cart)
    {
    }

    private function fail(string $field, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'errors' => [$field => [$message]],
        ], 422);
    }

    public function index(Request $request)
    {
        $items = WishlistItem::where('user_id', $request->user()->id)
            ->with(['product.category', 'product.vendor.vendorProfile'])
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 20), 50));

        return WishlistItemResource::collection($items);
    }

    // Just the product ids, to fill the hearts on product lists
    public function ids(Request $request): JsonResponse
    {
        $ids = WishlistItem::where('user_id', $request->user()->id)->pluck('product_id');

        return response()->json(['data' => $ids]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
        ]);

        $user = $request->user();
        $product = Product::visible()->find($data['product_id']);

        if (! $product) {
            return $this->fail('product_id', 'This product is not available.');
        }

        $item = WishlistItem::where('user_id', $user->id)->where('product_id', $product->id)->first();
        $created = false;

        if (! $item) {
            if (WishlistItem::where('user_id', $user->id)->count() >= self::MAX_ITEMS) {
                return response()->json([
                    'message' => 'Your wishlist can hold at most ' . self::MAX_ITEMS . ' products.',
                ], 422);
            }

            $item = WishlistItem::create(['user_id' => $user->id, 'product_id' => $product->id]);
            $created = true;
        }

        $item->load(['product.category', 'product.vendor.vendorProfile']);

        return (new WishlistItemResource($item))->response()->setStatusCode($created ? 201 : 200);
    }

    // Removing something that is not there is not an error
    public function destroy(Request $request, string $product): JsonResponse
    {
        WishlistItem::where('user_id', $request->user()->id)->where('product_id', $product)->delete();

        return response()->json(['message' => 'Removed from your wishlist.']);
    }

    public function moveToCart(Request $request, string $product): JsonResponse
    {
        $user = $request->user();

        $item = WishlistItem::where('user_id', $user->id)->where('product_id', $product)->firstOrFail();
        $found = Product::visible()->find($item->product_id);

        if (! $found) {
            return $this->fail('product_id', 'This product is no longer available.');
        }

        $line = CartItem::where('user_id', $user->id)->where('product_id', $found->id)->first();

        if (! $line && CartItem::where('user_id', $user->id)->count() >= CartService::MAX_LINES) {
            return response()->json([
                'message' => 'Your cart can hold at most ' . CartService::MAX_LINES . ' different products.',
            ], 422);
        }

        $quantity = ($line?->quantity ?? 0) + 1;

        if ($error = $this->cart->stockError($found, $quantity)) {
            return $this->fail('quantity', $error);
        }

        CartItem::updateOrCreate(
            ['user_id' => $user->id, 'product_id' => $found->id],
            ['quantity' => $quantity]
        );

        $item->delete();

        return response()->json(['data' => $this->cart->present($user)]);
    }
}
