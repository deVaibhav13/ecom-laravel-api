<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\UpdateVendorOrderStatusRequest;
use App\Http\Resources\VendorOrderResource;
use App\Http\Resources\VendorOrderSummaryResource;
use App\Models\VendorOrder;
use App\Services\OrderFulfillmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function __construct(private OrderFulfillmentService $fulfillment)
    {
    }

    private function owned(Request $request, string $order): VendorOrder
    {
        // Another vendor's order returns 404
        return VendorOrder::where('vendor_id', $request->user()->id)->findOrFail($order);
    }

    // How many orders are in each status (for tabs and badges)
    public function counts(Request $request): JsonResponse
    {
        $rows = DB::table('vendor_orders')
            ->where('vendor_id', $request->user()->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];
        foreach (OrderStatus::cases() as $case) {
            $counts[$case->value] = (int) ($rows[$case->value] ?? 0);
        }

        return response()->json(['data' => $counts]);
    }

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'in:pending,confirmed,shipped,delivered,cancelled'],
        ]);

        $orders = VendorOrder::where('vendor_id', $request->user()->id)
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->search, fn ($q, $s) => $q->whereHas('order', fn ($o) => $o->where(function ($w) use ($s) {
                $w->where('order_number', 'like', "%{$s}%")
                    ->orWhere('ship_name', 'like', "%{$s}%");
            })))
            ->with(['order', 'items'])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 50));

        return VendorOrderSummaryResource::collection($orders);
    }

    public function show(Request $request, string $order)
    {
        return new VendorOrderResource($this->owned($request, $order)->load(['order', 'items']));
    }

    public function updateStatus(UpdateVendorOrderStatusRequest $request, string $order)
    {
        $part = $this->owned($request, $order);

        $updated = $this->fulfillment->update(
            $part,
            OrderStatus::from($request->input('status')),
            $request->only(['tracking_number', 'carrier', 'reason'])
        );

        return new VendorOrderResource($updated);
    }
}
