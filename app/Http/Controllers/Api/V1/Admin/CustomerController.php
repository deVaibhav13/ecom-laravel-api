<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController
{
    private function customers(): Builder
    {
        return User::where('role', 'customer')->select('id', 'first_name', 'last_name', 'phone', 'email', 'created_at', 'is_active', 'email_verified_at');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['search' => 'nullable|string|max:120', 'is_active' => 'sometimes|boolean', 'per_page' => 'sometimes|integer|min:1|max:100']);
        $query = $this->customers();
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(fn ($q) => $q->where('email', 'like', $term)->orWhere('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('phone', 'like', $term));
        }
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return response()->json($query->orderByDesc('id')->paginate($request->integer('per_page', 20)));
    }

    public function show(int $customer): JsonResponse
    {
        $user = $this->customers()->findOrFail($customer);

        return response()->json(['data' => $user, 'orders' => Order::where('user_id', $user->id)->latest('id')->paginate(20, ['id', 'order_number', 'placed_at', 'grand_total', 'payment_status', 'status'])]);
    }

    public function update(Request $request, int $customer): JsonResponse
    {
        $request->validate(['is_active' => 'required|boolean']);

        return DB::transaction(function () use ($customer, $request) {
            $user = $this->customers()->lockForUpdate()->findOrFail($customer);
            $user->update(['is_active' => $request->boolean('is_active')]);
            if (! $user->is_active) {
                $user->tokens()->delete();
            }

            return response()->json(['data' => $user]);
        });
    }
}
