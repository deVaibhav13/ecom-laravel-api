<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cart\AddCartItemRequest;
use App\Http\Requests\Cart\MergeCartRequest;
use App\Http\Requests\Cart\UpdateCartItemRequest;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartController extends Controller
{
    public function __construct(private CartService $cart)
    {
    }

    // Every cart call returns the full, fresh cart so the frontend can re-render from one response
    private function respond(Request $request, array $extra = []): JsonResponse
    {
        return response()->json(['data' => $this->cart->present($request->user()), ...$extra]);
    }

    private function fail(string $field, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'errors' => [$field => [$message]],
        ], 422);
    }

    private function ownedItem(Request $request, string $item): CartItem
    {
        // Other customers' items return 404
        return CartItem::where('user_id', $request->user()->id)->findOrFail($item);
    }

    public function show(Request $request): JsonResponse
    {
        return $this->respond($request);
    }

    public function addItem(AddCartItemRequest $request): JsonResponse
    {
        $user = $request->user();

        $product = Product::visible()->find($request->integer('product_id'));

        if (! $product) {
            return $this->fail('product_id', 'This product is not available.');
        }

        $item = CartItem::where('user_id', $user->id)->where('product_id', $product->id)->first();

        if (! $item && CartItem::where('user_id', $user->id)->count() >= CartService::MAX_LINES) {
            return response()->json([
                'message' => 'Your cart can hold at most ' . CartService::MAX_LINES . ' different products.',
            ], 422);
        }

        $newQuantity = ($item?->quantity ?? 0) + $request->integer('quantity');

        if ($error = $this->cart->stockError($product, $newQuantity)) {
            return $this->fail('quantity', $error);
        }

        CartItem::updateOrCreate(
            ['user_id' => $user->id, 'product_id' => $product->id],
            ['quantity' => $newQuantity]
        );

        return $this->respond($request);
    }

    public function updateItem(UpdateCartItemRequest $request, string $item): JsonResponse
    {
        $line = $this->ownedItem($request, $item);
        $quantity = $request->integer('quantity');

        $product = Product::visible()->find($line->product_id);

        if (! $product) {
            return $this->fail('quantity', 'This product is no longer available. Remove it from your cart.');
        }

        if ($error = $this->cart->stockError($product, $quantity)) {
            return $this->fail('quantity', $error);
        }

        $line->update(['quantity' => $quantity]);

        return $this->respond($request);
    }

    public function removeItem(Request $request, string $item): JsonResponse
    {
        $this->ownedItem($request, $item)->delete();

        return $this->respond($request);
    }

    public function clear(Request $request): JsonResponse
    {
        CartItem::where('user_id', $request->user()->id)->delete();

        return $this->respond($request);
    }

    // Used right after login to move a guest cart (kept in the browser) into the account
    public function merge(MergeCartRequest $request): JsonResponse
    {
        $user = $request->user();

        // Same product listed twice: add the quantities together
        $wanted = [];
        foreach ($request->validated('items') as $row) {
            $id = (int) $row['product_id'];
            $wanted[$id] = ($wanted[$id] ?? 0) + (int) $row['quantity'];
        }

        $warnings = [];

        DB::transaction(function () use ($user, $wanted, &$warnings) {
            foreach ($wanted as $productId => $quantity) {
                $product = Product::visible()->find($productId);

                if (! $product) {
                    $warnings[] = [
                        'product_id' => $productId,
                        'code' => 'unavailable',
                        'message' => 'This product is not available.',
                    ];
                    continue;
                }

                if ($product->stock <= 0) {
                    $warnings[] = [
                        'product_id' => $productId,
                        'code' => 'out_of_stock',
                        'message' => 'This product is out of stock.',
                    ];
                    continue;
                }

                $item = CartItem::where('user_id', $user->id)->where('product_id', $productId)->first();

                if (! $item && CartItem::where('user_id', $user->id)->count() >= CartService::MAX_LINES) {
                    $warnings[] = [
                        'product_id' => $productId,
                        'code' => 'cart_full',
                        'message' => 'Your cart is full.',
                    ];
                    continue;
                }

                $newQuantity = ($item?->quantity ?? 0) + $quantity;
                $cap = min($product->stock, CartService::MAX_QUANTITY);

                if ($newQuantity > $cap) {
                    $newQuantity = $cap;
                    $warnings[] = [
                        'product_id' => $productId,
                        'code' => 'quantity_reduced',
                        'message' => 'The quantity was reduced to ' . $cap . ' because of the available stock.',
                    ];
                }

                CartItem::updateOrCreate(
                    ['user_id' => $user->id, 'product_id' => $productId],
                    ['quantity' => $newQuantity]
                );
            }
        });

        return $this->respond($request, ['warnings' => $warnings]);
    }
}
