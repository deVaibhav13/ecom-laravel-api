<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\ReportRange;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    private function wantsCsv(Request $request): bool
    {
        return $request->input('format') === 'csv';
    }

    private function limit(Request $request): int
    {
        if ($this->wantsCsv($request)) {
            return 10000;
        }

        return min(max($request->integer('limit', 50), 1), 500);
    }

    // Checks the common inputs before any heavy query runs
    private function begin(Request $request): ReportRange
    {
        $request->validate([
            'format' => ['nullable', 'in:json,csv'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        return ReportRange::fromRequest($request);
    }

    // $columns maps a row key to its heading in the CSV
    private function respond(Request $request, string $name, ?ReportRange $range, array $columns, array $rows, array $summary = [])
    {
        if ($this->wantsCsv($request)) {
            $suffix = $range ? $range->start->format('Y-m-d') . '_to_' . $range->end->format('Y-m-d') : now()->format('Y-m-d');

            return $this->csv("{$name}_{$suffix}.csv", $columns, $rows);
        }

        return response()->json([
            'data' => $rows,
            'summary' => (object) $summary,
            'range' => $range?->toArray(),
        ]);
    }

    private function csv(string $filename, array $columns, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8
            fputcsv($out, array_values($columns), ',', '"', '');

            foreach ($rows as $row) {
                $line = [];

                foreach (array_keys($columns) as $key) {
                    $value = $row[$key] ?? '';

                    if (is_bool($value)) {
                        $value = $value ? 'yes' : 'no';
                    }

                    // A cell that starts with = + - or @ could run as a formula in a spreadsheet
                    if (is_string($value) && $value !== '' && ! is_numeric($value) && preg_match('/^[=+\-@]/', $value)) {
                        $value = "'" . $value;
                    }

                    $line[] = $value;
                }

                fputcsv($out, $line, ',', '"', '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function sales(Request $request)
    {
        $request->validate(['group_by' => ['nullable', 'in:day,week,month']]);
        $range = $this->begin($request);

        $result = $this->reports->sales($range, $request->input('group_by', 'day'));

        return $this->respond($request, 'sales', $range, [
            'period' => 'Period',
            'orders' => 'Orders',
            'subtotal' => 'Subtotal',
            'discount_total' => 'Discount',
            'shipping_total' => 'Shipping',
            'tax_total' => 'Tax',
            'grand_total' => 'Total',
        ], $result['rows'], $result['summary']);
    }

    public function products(Request $request)
    {
        $request->validate(['sort' => ['nullable', 'in:units,revenue']]);
        $range = $this->begin($request);

        $rows = $this->reports->topProducts($range, $request->input('sort', 'units'), $this->limit($request));

        return $this->respond($request, 'products', $range, [
            'product_id' => 'Product ID',
            'name' => 'Product',
            'vendor_name' => 'Vendor',
            'orders' => 'Orders',
            'units_sold' => 'Units sold',
            'revenue' => 'Revenue',
        ], $rows);
    }

    public function vendors(Request $request)
    {
        $range = $this->begin($request);

        $rows = $this->reports->topVendors($range, $this->limit($request));

        return $this->respond($request, 'vendors', $range, [
            'vendor_id' => 'Vendor ID',
            'business_name' => 'Vendor',
            'orders' => 'Orders',
            'sales' => 'Sales',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            'cancellation_rate' => 'Cancellation rate (%)',
        ], $rows);
    }

    public function customers(Request $request)
    {
        $range = $this->begin($request);

        $rows = $this->reports->topCustomers($range, $this->limit($request));

        return $this->respond($request, 'customers', $range, [
            'user_id' => 'Customer ID',
            'name' => 'Name',
            'email' => 'Email',
            'orders' => 'Orders',
            'total_spent' => 'Total spent',
            'last_order_at' => 'Last order',
        ], $rows);
    }

    public function coupons(Request $request)
    {
        $range = $this->begin($request);

        $rows = $this->reports->couponUsage($range, $this->limit($request));

        return $this->respond($request, 'coupons', $range, [
            'code' => 'Code',
            'type' => 'Type',
            'value' => 'Value',
            'uses' => 'Uses',
            'discount_total' => 'Discount given',
        ], $rows);
    }

    // Not tied to a date range: the stock right now
    public function inventory(Request $request)
    {
        $request->validate([
            'format' => ['nullable', 'in:json,csv'],
            'threshold' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $threshold = $request->integer('threshold', (int) config('shop.low_stock_threshold', 5));
        $result = $this->reports->inventory($threshold, $this->limit($request));

        return $this->respond($request, 'inventory', null, [
            'product_id' => 'Product ID',
            'name' => 'Product',
            'sku' => 'SKU',
            'stock' => 'Stock',
            'vendor_name' => 'Vendor',
            'out_of_stock' => 'Out of stock',
        ], $result['rows'], $result['summary']);
    }
}
