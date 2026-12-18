<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class InvoiceController
{
    public function show(Request $request, int $order): Response
    {
        $invoice = Order::when($request->user()->isCustomer(), fn ($query) => $query->where('user_id', $request->user()->id))->findOrFail($order);
        abort_if($invoice->status === OrderStatus::Cancelled, 422, 'Cancelled order.');
        $items = $invoice->items()->whereHas('vendorOrder', fn ($query) => $query->where('status', '!=', 'cancelled'))->get();
        $refunds = DB::table('order_returns')->whereIn('order_item_id', $items->modelKeys())->where('status', 'refunded')->sum('amount');

        return response()->view('invoices.show', ['order' => $invoice, 'items' => $items, 'refunds' => $refunds])->header('Cache-Control', 'private, no-store')->header('X-Frame-Options','DENY');
    }
}
