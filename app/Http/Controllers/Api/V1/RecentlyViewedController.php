<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class RecentlyViewedController
{
    private const CAPACITY = 20;

    private function history(Request $request): Builder
    {
        return DB::table('recent_product_views')->where('user_id', $request->user()->id);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['limit' => 'sometimes|integer|min:1|max:20']);
        $products = Product::visible()->select('products.*')
            ->join('recent_product_views as views', 'views.product_id', '=', 'products.id')
            ->where('views.user_id', $request->user()->id)->orderByDesc('views.id')
            ->with(['category', 'vendor.vendorProfile'])->limit($request->integer('limit', self::CAPACITY))->get();

        return ProductResource::collection($products);
    }

    public function store(Request $request): Response
    {
        $request->validate(['product_id' => 'required|integer|min:1']);
        $id = $request->integer('product_id');
        DB::transaction(function () use ($request, $id) {
            User::lockForUpdate()->findOrFail($request->user()->id);
            Product::visible()->without('images')->findOrFail($id, ['id']);
            // Reinsert so even views within the same second have a stable order.
            $this->history($request)->where('product_id', $id)->delete();
            $this->history($request)->insert(['user_id' => $request->user()->id, 'product_id' => $id]);
            $oldest = $this->history($request)->orderByDesc('id')->offset(self::CAPACITY - 1)->value('id');
            if ($oldest !== null) {
                $this->history($request)->where('id', '<', $oldest)->delete();
            }
        });

        return response()->noContent();
    }

    public function destroy(Request $request, int $product): Response
    {
        $this->history($request)->where('product_id', $product)->delete();

        return response()->noContent();
    }

    public function clear(Request $request): Response
    {
        $this->history($request)->delete();

        return response()->noContent();
    }
}
