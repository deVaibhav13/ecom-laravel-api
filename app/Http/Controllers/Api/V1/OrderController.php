<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Address;
use App\Models\Order;
use App\Notifications\NewVendorOrderNotification;
use App\Notifications\OrderPlacedNotification;
use App\Services\OrderService;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders)
    {
    }

    private function ownedOrder(Request $request, string $order): Order
    {
        // Other customers' orders return 404
        return Order::where('user_id', $request->user()->id)->findOrFail($order);
    }

    public function index(Request $request)
    {
        $orders = Order::where('user_id', $request->user()->id)
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->withCount('items')
            ->with('items')
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 10), 50));

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $user = $request->user();

        $address = Address::where('user_id', $user->id)->find($request->integer('address_id'));

        if (! $address) {
            $message = 'Please choose one of your saved addresses.';

            return response()->json([
                'message' => $message,
                'errors' => ['address_id' => [$message]],
            ], 422);
        }

        $order = $this->orders->place(
            $user,
            $address,
            $request->input('payment_method'),
            $request->input('notes'),
            $request->input('coupon_code')
        );

        // Emails go out after the order is saved, and never break the order
        Notifier::send($user, new OrderPlacedNotification($order));

        foreach ($order->vendorOrders as $part) {
            if ($part->vendor) {
                Notifier::send($part->vendor, new NewVendorOrderNotification($part));
            }
        }

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $order)
    {
        $found = $this->ownedOrder($request, $order)
            ->load(['vendorOrders.vendor.vendorProfile', 'vendorOrders.items']);

        return new OrderResource($found);
    }

    public function cancel(Request $request, string $order)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $found = $this->ownedOrder($request, $order);

        return new OrderResource($this->orders->cancel($found, $request->input('reason')));
    }
}
