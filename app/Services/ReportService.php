<?php

namespace App\Services;

use App\Models\Order;
use App\Support\ReportRange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// All the numbers behind the admin dashboard and reports.
// "Sales" means orders that are not cancelled, counted on the day they were placed.
class ReportService
{
    private function money(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function cents(float|int|string|null $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    private function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    // ------------------------------------------------------------------ KPIs

    private function rawKpis(ReportRange $range): array
    {
        $from = $range->dbStart();
        $to = $range->dbEnd();

        $valid = fn () => DB::table('orders')
            ->whereBetween('placed_at', [$from, $to])
            ->where('status', '!=', 'cancelled');

        $orders = $valid()
            ->selectRaw('count(*) as orders, coalesce(sum(grand_total), 0) as sales, coalesce(sum(discount_total), 0) as discounts')
            ->first();

        $collected = $valid()->where('payment_status', 'paid')->sum('grand_total');

        $items = DB::table('order_items as oi')
            ->join('vendor_orders as vo', 'vo.id', '=', 'oi.vendor_order_id')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->whereBetween('o.placed_at', [$from, $to])
            ->where('o.status', '!=', 'cancelled')
            ->where('vo.status', '!=', 'cancelled')
            ->sum('oi.quantity');

        $cancelled = DB::table('orders')
            ->whereBetween('placed_at', [$from, $to])
            ->where('status', 'cancelled')
            ->count();

        $customers = DB::table('users')
            ->where('role', 'customer')
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $vendors = DB::table('vendor_profiles')
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $count = (int) $orders->orders;
        $sales = (float) $orders->sales;

        return [
            'sales' => $sales,
            'orders' => $count,
            'average_order_value' => $count ? $sales / $count : 0,
            'items_sold' => (int) $items,
            'collected' => (float) $collected,
            'discounts' => (float) $orders->discounts,
            'cancelled_orders' => (int) $cancelled,
            'new_customers' => (int) $customers,
            'new_vendors' => (int) $vendors,
        ];
    }

    private function metric(float|int $current, float|int $previous, bool $money): array
    {
        $change = $previous != 0 ? round((($current - $previous) / $previous) * 100, 1) : null;

        return [
            'value' => $money ? $this->money($current) : (int) $current,
            'previous' => $money ? $this->money($previous) : (int) $previous,
            'change_percent' => $change,
        ];
    }

    public function kpis(ReportRange $range): array
    {
        $now = $this->rawKpis($range);
        $before = $this->rawKpis($range->previous());

        $moneyKeys = ['sales', 'average_order_value', 'collected', 'discounts'];
        $result = [];

        foreach ($now as $key => $value) {
            $result[$key] = $this->metric($value, $before[$key], in_array($key, $moneyKeys, true));
        }

        return $result;
    }

    // ------------------------------------------------------------------ sales over time

    private function bucketKeys(ReportRange $range, string $group): array
    {
        if ($group === 'day') {
            return $range->days();
        }

        $keys = [];

        if ($group === 'week') {
            $week = $range->start->copy()->startOfWeek();

            while ($week->lte($range->end)) {
                $keys[] = $week->format('Y-m-d');
                $week->addWeek();
            }

            return $keys;
        }

        $month = $range->start->copy()->startOfMonth();

        while ($month->lte($range->end)) {
            $keys[] = $month->format('Y-m');
            $month->addMonthNoOverflow();
        }

        return $keys;
    }

    private function bucketKey(Carbon $time, string $group): string
    {
        return match ($group) {
            'week' => $time->copy()->startOfWeek()->format('Y-m-d'),
            'month' => $time->format('Y-m'),
            default => $time->format('Y-m-d'),
        };
    }

    // Grouped here, not in SQL, so SQLite and MySQL give the same days, weeks and months
    public function sales(ReportRange $range, string $group = 'day'): array
    {
        $empty = ['orders' => 0, 'subtotal' => 0, 'discount' => 0, 'shipping' => 0, 'tax' => 0, 'grand' => 0];
        $buckets = array_fill_keys($this->bucketKeys($range, $group), $empty);

        $shopTz = ReportRange::timezone();
        $appTz = config('app.timezone');

        $rows = DB::table('orders')
            ->whereBetween('placed_at', [$range->dbStart(), $range->dbEnd()])
            ->where('status', '!=', 'cancelled')
            ->select(['placed_at', 'subtotal', 'discount_total', 'shipping_total', 'tax_total', 'grand_total'])
            ->cursor();

        foreach ($rows as $row) {
            $key = $this->bucketKey(Carbon::parse($row->placed_at, $appTz)->setTimezone($shopTz), $group);

            if (! isset($buckets[$key])) {
                continue;
            }

            $buckets[$key]['orders']++;
            $buckets[$key]['subtotal'] += $this->cents($row->subtotal);
            $buckets[$key]['discount'] += $this->cents($row->discount_total);
            $buckets[$key]['shipping'] += $this->cents($row->shipping_total);
            $buckets[$key]['tax'] += $this->cents($row->tax_total);
            $buckets[$key]['grand'] += $this->cents($row->grand_total);
        }

        $data = [];
        $totals = $empty;

        foreach ($buckets as $key => $b) {
            $data[] = [
                'period' => $key,
                'orders' => $b['orders'],
                'subtotal' => $this->fromCents($b['subtotal']),
                'discount_total' => $this->fromCents($b['discount']),
                'shipping_total' => $this->fromCents($b['shipping']),
                'tax_total' => $this->fromCents($b['tax']),
                'grand_total' => $this->fromCents($b['grand']),
            ];

            foreach ($totals as $field => $sum) {
                $totals[$field] = $sum + $b[$field];
            }
        }

        return [
            'rows' => $data,
            'summary' => [
                'orders' => $totals['orders'],
                'subtotal' => $this->fromCents($totals['subtotal']),
                'discount_total' => $this->fromCents($totals['discount']),
                'shipping_total' => $this->fromCents($totals['shipping']),
                'tax_total' => $this->fromCents($totals['tax']),
                'grand_total' => $this->fromCents($totals['grand']),
            ],
        ];
    }

    // ------------------------------------------------------------------ rankings

    public function topProducts(ReportRange $range, string $sort = 'units', int $limit = 50): array
    {
        $rows = DB::table('order_items as oi')
            ->join('vendor_orders as vo', 'vo.id', '=', 'oi.vendor_order_id')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('vendor_profiles as vp', 'vp.user_id', '=', 'oi.vendor_id')
            ->whereBetween('o.placed_at', [$range->dbStart(), $range->dbEnd()])
            ->where('o.status', '!=', 'cancelled')
            ->where('vo.status', '!=', 'cancelled')
            ->whereNotNull('oi.product_id')
            ->groupBy('oi.product_id', 'oi.vendor_id', 'vp.business_name')
            ->selectRaw('oi.product_id, max(oi.product_name) as name, max(p.slug) as slug, oi.vendor_id, vp.business_name as vendor_name, sum(oi.quantity) as units_sold, sum(oi.line_total) as revenue, count(distinct oi.order_id) as orders')
            ->orderByDesc($sort === 'revenue' ? 'revenue' : 'units_sold')
            ->orderBy('oi.product_id')
            ->limit($limit)
            ->get();

        return $rows->map(fn ($r) => [
            'product_id' => (int) $r->product_id,
            'name' => $r->name,
            'slug' => $r->slug,
            'vendor_id' => (int) $r->vendor_id,
            'vendor_name' => $r->vendor_name,
            'orders' => (int) $r->orders,
            'units_sold' => (int) $r->units_sold,
            'revenue' => $this->money($r->revenue),
        ])->all();
    }

    public function topVendors(ReportRange $range, int $limit = 50): array
    {
        $rows = DB::table('vendor_orders as vo')
            ->join('orders as o', 'o.id', '=', 'vo.order_id')
            ->leftJoin('vendor_profiles as vp', 'vp.user_id', '=', 'vo.vendor_id')
            ->whereBetween('o.placed_at', [$range->dbStart(), $range->dbEnd()])
            ->groupBy('vo.vendor_id', 'vp.business_name')
            ->selectRaw("vo.vendor_id, vp.business_name, sum(case when vo.status != 'cancelled' then 1 else 0 end) as orders, sum(case when vo.status != 'cancelled' then vo.subtotal else 0 end) as sales, sum(case when vo.status = 'delivered' then 1 else 0 end) as delivered, sum(case when vo.status = 'cancelled' then 1 else 0 end) as cancelled")
            ->orderByDesc('sales')
            ->orderBy('vo.vendor_id')
            ->limit($limit)
            ->get();

        return $rows->map(function ($r) {
            $orders = (int) $r->orders;
            $cancelled = (int) $r->cancelled;
            $all = $orders + $cancelled;

            return [
                'vendor_id' => (int) $r->vendor_id,
                'business_name' => $r->business_name,
                'orders' => $orders,
                'sales' => $this->money($r->sales),
                'delivered' => (int) $r->delivered,
                'cancelled' => $cancelled,
                'cancellation_rate' => $all ? round($cancelled / $all * 100, 1) : 0,
            ];
        })->all();
    }

    public function topCustomers(ReportRange $range, int $limit = 50): array
    {
        $rows = DB::table('orders as o')
            ->join('users as u', 'u.id', '=', 'o.user_id')
            ->whereBetween('o.placed_at', [$range->dbStart(), $range->dbEnd()])
            ->where('o.status', '!=', 'cancelled')
            ->groupBy('u.id', 'u.first_name', 'u.last_name', 'u.email')
            ->selectRaw('u.id as user_id, u.first_name, u.last_name, u.email, count(*) as orders, sum(o.grand_total) as spent, max(o.placed_at) as last_order_at')
            ->orderByDesc('spent')
            ->orderBy('u.id')
            ->limit($limit)
            ->get();

        return $rows->map(fn ($r) => [
            'user_id' => (int) $r->user_id,
            'name' => trim($r->first_name . ' ' . $r->last_name),
            'email' => $r->email,
            'orders' => (int) $r->orders,
            'total_spent' => $this->money($r->spent),
            'last_order_at' => $r->last_order_at
                ? Carbon::parse($r->last_order_at, config('app.timezone'))->toIso8601String()
                : null,
        ])->all();
    }

    public function couponUsage(ReportRange $range, int $limit = 50): array
    {
        $rows = DB::table('coupon_usages as cu')
            ->join('coupons as c', 'c.id', '=', 'cu.coupon_id')
            ->whereBetween('cu.created_at', [$range->dbStart(), $range->dbEnd()])
            ->groupBy('c.id', 'c.code', 'c.type', 'c.value')
            ->selectRaw('c.id as coupon_id, c.code, c.type, c.value, count(*) as uses, sum(cu.discount_amount) as discount_total')
            ->orderByDesc('uses')
            ->orderBy('c.id')
            ->limit($limit)
            ->get();

        return $rows->map(fn ($r) => [
            'coupon_id' => (int) $r->coupon_id,
            'code' => $r->code,
            'type' => $r->type,
            'value' => $this->money($r->value),
            'uses' => (int) $r->uses,
            'discount_total' => $this->money($r->discount_total),
        ])->all();
    }

    // ------------------------------------------------------------------ stock

    public function inventory(int $threshold, int $limit = 100): array
    {
        $active = fn () => DB::table('products as p')
            ->whereNull('p.deleted_at')
            ->where('p.status', 'active');

        $rows = $active()
            ->leftJoin('vendor_profiles as vp', 'vp.user_id', '=', 'p.vendor_id')
            ->where('p.stock', '<=', $threshold)
            ->orderBy('p.stock')
            ->orderBy('p.name')
            ->limit($limit)
            ->select(['p.id', 'p.name', 'p.sku', 'p.stock', 'p.vendor_id', 'vp.business_name'])
            ->get();

        return [
            'rows' => $rows->map(fn ($r) => [
                'product_id' => (int) $r->id,
                'name' => $r->name,
                'sku' => $r->sku,
                'stock' => (int) $r->stock,
                'vendor_id' => (int) $r->vendor_id,
                'vendor_name' => $r->business_name,
                'out_of_stock' => (int) $r->stock === 0,
            ])->all(),
            'summary' => [
                'threshold' => $threshold,
                'active_products' => $active()->count(),
                'low_stock' => $active()->where('p.stock', '>', 0)->where('p.stock', '<=', $threshold)->count(),
                'out_of_stock' => $active()->where('p.stock', 0)->count(),
            ],
        ];
    }

    // ------------------------------------------------------------------ dashboard pieces

    public function orderStatusBreakdown(ReportRange $range): array
    {
        $rows = DB::table('orders')
            ->whereBetween('placed_at', [$range->dbStart(), $range->dbEnd()])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $result = [];

        foreach (['pending', 'confirmed', 'shipped', 'delivered', 'cancelled'] as $status) {
            $result[$status] = (int) ($rows[$status] ?? 0);
        }

        return $result;
    }

    // Things waiting for the admin, whatever the date range is
    public function attention(): array
    {
        $threshold = (int) config('shop.low_stock_threshold', 5);

        $cod = DB::table('orders')
            ->where('status', 'delivered')
            ->where('payment_method', 'cod')
            ->where('payment_status', 'pending')
            ->selectRaw('count(*) as total, coalesce(sum(grand_total), 0) as amount')
            ->first();

        $activeProducts = fn () => DB::table('products')->whereNull('deleted_at')->where('status', 'active');

        return [
            'pending_orders' => DB::table('orders')->where('status', 'pending')->count(),
            'pending_vendor_applications' => DB::table('vendor_profiles')->where('status', 'pending')->count(),
            'pending_product_reviews' => DB::table('products')->whereNull('deleted_at')->where('status', 'pending')->count(),
            'low_stock_products' => $activeProducts()->where('stock', '>', 0)->where('stock', '<=', $threshold)->count(),
            'out_of_stock_products' => $activeProducts()->where('stock', 0)->count(),
            'cod_to_collect' => [
                'count' => (int) $cod->total,
                'amount' => $this->money($cod->amount),
            ],
        ];
    }

    public function recentOrders(int $limit = 5): array
    {
        return Order::orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'order_number', 'ship_name', 'grand_total', 'status', 'payment_status', 'placed_at'])
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'customer_name' => $o->ship_name,
                'grand_total' => $o->grand_total,
                'status' => $o->status->value,
                'payment_status' => $o->payment_status->value,
                'placed_at' => $o->placed_at,
            ])
            ->all();
    }
}
