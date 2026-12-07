<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewService
{
    // The delivered purchase that lets this customer review the product, if any
    public function eligibleItem(User $user, int $productId): ?OrderItem
    {
        return OrderItem::where('product_id', $productId)
            ->whereHas('order', fn ($q) => $q->where('user_id', $user->id))
            ->whereHas('vendorOrder', fn ($q) => $q->where('status', OrderStatus::Delivered->value))
            ->orderByDesc('id')
            ->first();
    }

    // Keeps the average rating on the product up to date (only published reviews count)
    public function refreshProduct(int $productId): void
    {
        $stats = Review::where('product_id', $productId)
            ->where('status', Review::PUBLISHED)
            ->selectRaw('count(*) as total, avg(rating) as average')
            ->first();

        Product::withTrashed()->where('id', $productId)->update([
            'rating_count' => (int) ($stats->total ?? 0),
            'rating_avg' => round((float) ($stats->average ?? 0), 2),
        ]);
    }

    public function summary(int $productId): array
    {
        $rows = DB::table('reviews')
            ->where('product_id', $productId)
            ->where('status', Review::PUBLISHED)
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribution = [];
        $count = 0;
        $sum = 0;

        foreach ([5, 4, 3, 2, 1] as $stars) {
            $n = (int) ($rows[$stars] ?? 0);
            $distribution[(string) $stars] = $n;
            $count += $n;
            $sum += $n * $stars;
        }

        return [
            'average' => $count ? round($sum / $count, 2) : 0,
            'count' => $count,
            'distribution' => $distribution,
        ];
    }
}
