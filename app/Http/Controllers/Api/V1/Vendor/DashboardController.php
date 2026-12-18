<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Models\Product;
use App\Services\OrderService;
use App\Support\ReportRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController
{
    public function index(Request $request, OrderService $money): JsonResponse
    {
        $range = ReportRange::fromRequest($request);
        $id = $request->user()->id;
        $orders = DB::table('vendor_orders as v')->join('orders as o', 'o.id', '=', 'v.order_id')->where('v.vendor_id', $id)->whereBetween('o.placed_at', [$range->dbStart(), $range->dbEnd()]);
        $days = array_fill_keys($range->days(), 0);
        $counts = [];
        foreach ((clone $orders)->select('v.status', 'v.subtotal', 'o.placed_at')->cursor() as $part) {
            $counts[$part->status] = ($counts[$part->status] ?? 0) + 1;
            if ($part->status === 'delivered') {
                $date = Carbon::parse($part->placed_at)->setTimezone(ReportRange::timezone())->toDateString();
                $days[$date] += $money->toCents($part->subtotal);
            }
        }
        $lines = (clone $orders)->join('order_items as i', 'i.vendor_order_id', '=', 'v.id')->where('v.status', 'delivered');
        $refunds = (clone $lines)->join('order_returns as r', 'r.order_item_id', '=', 'i.id')->where('r.status', 'refunded')->sum('r.amount');
        $products = Product::where('vendor_id', $id)->where('status', 'active')->where('is_active', true);

        return response()->json(['data' => [
            'range' => $range->toArray(), 'currency' => config('shop.currency'), 'order_status' => $counts,
            'delivered_subtotal' => $money->money(array_sum($days)),
            'customer_refunds' => $money->money($money->toCents($refunds)),
            'daily_subtotals' => array_map(fn ($value) => $money->money($value), $days),
            'top_products' => $lines->groupBy('i.product_id')->selectRaw('i.product_id, max(i.product_name) as name, sum(i.quantity) as units')->orderByDesc('units')->limit(5)->get(),
            'active_products' => $products->count(), 'low_stock' => $products->where('stock', '<=', config('shop.low_stock_threshold'))->count(),
        ]]);
    }
}
