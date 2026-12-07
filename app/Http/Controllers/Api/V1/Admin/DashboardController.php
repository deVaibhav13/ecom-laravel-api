<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\ReportRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $range = ReportRange::fromRequest($request);

        // A long range is drawn by month, a short one by day
        $group = $range->dayCount() > 92 ? 'month' : 'day';
        $sales = $this->reports->sales($range, $group);

        return response()->json([
            'data' => [
                'range' => $range->toArray(),
                'currency' => config('shop.currency'),
                'kpis' => $this->reports->kpis($range),
                'chart_group' => $group,
                'sales_chart' => array_map(fn ($row) => [
                    'date' => $row['period'],
                    'orders' => $row['orders'],
                    'sales' => $row['grand_total'],
                ], $sales['rows']),
                'order_status' => $this->reports->orderStatusBreakdown($range),
                'top_products' => $this->reports->topProducts($range, 'units', 5),
                'top_vendors' => $this->reports->topVendors($range, 5),
                'recent_orders' => $this->reports->recentOrders(5),
                'attention' => $this->reports->attention(),
            ],
        ]);
    }
}
