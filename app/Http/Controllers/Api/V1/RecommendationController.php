<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class RecommendationController
{
    public function related(Request $request, string $slug): AnonymousResourceCollection
    {
        $source = Product::visible()->without('images')->where('slug', $slug)->firstOrFail();
        $query = Product::visible()->whereKeyNot($source->id)->where('category_id', $source->category_id);
        if ($source->variant_group !== null) {
            $query->where(fn ($q) => $q->whereNull('variant_group')->orWhere('variant_group', '!=', $source->variant_group)->orWhere('vendor_id', '!=', $source->vendor_id));
        }
        $query->orderByRaw('ABS(price - ?) ASC', [$source->price]);

        return $this->ranked($request, $query);
    }

    public function personalized(Request $request): AnonymousResourceCollection
    {
        $id = $request->user()->id;
        $views = DB::table('recent_product_views')->where('user_id', $id)->select('product_id');
        $saved = DB::table('wishlist_items')->where('user_id', $id)->select('product_id');
        $interests = Product::visible()->where(fn ($q) => $q->whereIn('id', $views)->orWhereIn('id', $saved))->select('category_id')->toBase();
        $query = Product::visible()->whereNotIn('id', $views)->whereNotIn('id', $saved)
            ->orderByRaw('CASE WHEN category_id IN ('.$interests->toSql().') THEN 0 ELSE 1 END', $interests->getBindings());

        return $this->ranked($request, $query);
    }

    private function ranked(Request $request, Builder $query): AnonymousResourceCollection
    {
        $request->validate(['limit' => 'sometimes|integer|min:1|max:20']);
        $products = $query->where('stock', '>', 0)->with(['category', 'vendor.vendorProfile'])
            ->orderByDesc('rating_avg')->orderByDesc('rating_count')->orderByDesc('id')
            ->limit($request->integer('limit', 8))->get();

        return ProductResource::collection($products);
    }
}
