<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(DB::table('order_returns as r')->join('order_items as i', 'i.id', '=', 'r.order_item_id')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->when($request->user()->isCustomer(), fn ($q) => $q->where('o.user_id', $request->user()->id))
            ->select('r.*', 'o.order_number', 'i.product_name', 'i.quantity', 'i.product_sku')->orderByDesc('r.id')->paginate(20));
    }

    public function store(Request $request, OrderService $money): JsonResponse
    {
        $data = $request->validate(['order_item_id' => 'required|integer', 'reason' => 'required|string|max:500']);

        return DB::transaction(function () use ($request, $data, $money) {
            $item = OrderItem::lockForUpdate()->findOrFail($data['order_item_id']);
            $order = Order::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($item->order_id);
            if ($order->status !== OrderStatus::Delivered || $item->vendorOrder->status !== OrderStatus::Delivered || $order->payment_status !== PaymentStatus::Paid || DB::table('order_returns')->where('order_item_id', $item->id)->exists()) {
                throw ValidationException::withMessages(['order_item_id' => 'Only paid, delivered lines without a prior return qualify.']);
            }
            // Allocate the final charge by cumulative line value so rounding never loses a cent.
            $before = $money->toCents($order->items()->whereHas('vendorOrder', fn ($q) => $q->where('status', 'delivered'))->where('id', '<', $item->id)->sum('line_total'));
            $total = $money->toCents($order->grand_total);
            $base = $money->toCents($order->subtotal);
            $share = fn (int $value): int => (int) round($total * $value / max(1, $base));
            $amount = $share($before + $money->toCents($item->line_total)) - $share($before);
            $id = DB::table('order_returns')->insertGetId($data + ['amount' => $money->money($amount), 'created_at' => now(), 'updated_at' => now()]);

            return response()->json(['data' => DB::table('order_returns')->find($id)], 201);
        });
    }

    public function update(Request $request, int $id, OrderService $money): JsonResponse
    {
        $data = $request->validate(['status' => 'required|in:approved,rejected,refunded', 'reference' => 'required_if:status,refunded|string|max:120|unique:order_returns,reference', 'restock' => 'sometimes|boolean']);

        return DB::transaction(function () use ($data, $id, $request, $money) {
            $row = DB::table('order_returns')->lockForUpdate()->find($id);
            abort_unless($row, 404);
            $refund = $data['status'] === 'refunded';
            abort_unless($row->status === ($refund ? 'approved' : 'requested'), 422, 'Invalid return transition.');
            $changes = ['status' => $data['status'], 'updated_at' => now(), 'processed_by' => $request->user()->id];
            if ($refund) {
                $item = OrderItem::lockForUpdate()->findOrFail($row->order_item_id);
                $order = Order::lockForUpdate()->findOrFail($item->order_id);
                abort_unless($order->payment_status === PaymentStatus::Paid, 422, 'Order must be paid.');
                $changes['reference'] = $data['reference'];
                if ($data['restock'] ?? false) {
                    abort_unless(Product::withTrashed()->whereKey($item->product_id)->increment('stock', $item->quantity), 422, 'Product unavailable.');
                    $changes['restocked'] = true;
                }
                $prior = DB::table('order_returns')->whereIn('order_item_id', $order->items()->select('id'))->where('status', 'refunded')->sum('amount');
                $sum = $money->toCents($prior) + $money->toCents($row->amount);
                abort_if($sum > $money->toCents($order->grand_total), 422);
                if ($sum === $money->toCents($order->grand_total)) {
                    $order->update(['payment_status' => PaymentStatus::Refunded]);
                }
            }
            DB::table('order_returns')->where('id', $id)->update($changes);

            return response()->json(['data' => DB::table('order_returns')->find($id)]);
        });
    }
}
