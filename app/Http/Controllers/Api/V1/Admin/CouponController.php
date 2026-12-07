<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCouponRequest;
use App\Http\Requests\Admin\UpdateCouponRequest;
use App\Http\Resources\CouponResource;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class CouponController extends Controller
{
    // A start date alone means the start of that day, an end date alone means the end of that day
    private function prepare(array $data): array
    {
        foreach (['starts_at' => 'startOfDay', 'expires_at' => 'endOfDay'] as $field => $method) {
            if (! empty($data[$field]) && strlen(trim((string) $data[$field])) <= 10) {
                $data[$field] = Carbon::parse($data[$field])->{$method}();
            }
        }

        return $data;
    }

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'in:active,inactive,scheduled,expired,exhausted'],
        ]);

        $coupons = Coupon::query()
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('code', 'like', '%' . strtoupper($s) . '%')->orWhere('description', 'like', "%{$s}%");
            }))
            ->when($request->status, function ($q, $status) {
                $now = now();

                match ($status) {
                    'inactive' => $q->where('is_active', false),
                    'scheduled' => $q->where('is_active', true)->where('starts_at', '>', $now),
                    'expired' => $q->where('is_active', true)->where('expires_at', '<', $now),
                    'exhausted' => $q->where('is_active', true)->whereNotNull('usage_limit')->whereColumn('used_count', '>=', 'usage_limit'),
                    default => $q->where('is_active', true)
                        ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                        ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>=', $now))
                        ->where(fn ($w) => $w->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit')),
                };
            })
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 100));

        return CouponResource::collection($coupons);
    }

    public function store(StoreCouponRequest $request): JsonResponse
    {
        $coupon = Coupon::create($this->prepare($request->validated()));

        return (new CouponResource($coupon->fresh()))->response()->setStatusCode(201);
    }

    public function show(string $coupon)
    {
        return new CouponResource(Coupon::findOrFail($coupon));
    }

    public function update(UpdateCouponRequest $request, string $coupon)
    {
        $item = Coupon::findOrFail($coupon);
        $item->update($this->prepare($request->validated()));

        return new CouponResource($item->fresh());
    }

    public function destroy(string $coupon): JsonResponse
    {
        $item = Coupon::findOrFail($coupon);

        if ($item->used_count > 0 || $item->usages()->exists()) {
            $message = 'This coupon has been used. Deactivate it instead of deleting it.';

            return response()->json(['message' => $message], 422);
        }

        $item->delete();

        return response()->json(['message' => 'Coupon deleted.']);
    }
}
