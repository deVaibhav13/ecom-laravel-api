<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Address\StoreAddressRequest;
use App\Http\Requests\Address\UpdateAddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    private const MAX_ADDRESSES = 10;

    private function owned(Request $request, string $address): Address
    {
        // Other users' addresses return 404
        return Address::where('user_id', $request->user()->id)->findOrFail($address);
    }

    public function index(Request $request)
    {
        $addresses = Address::where('user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        return AddressResource::collection($addresses);
    }

    public function store(StoreAddressRequest $request): JsonResponse
    {
        $user = $request->user();
        $count = Address::where('user_id', $user->id)->count();

        if ($count >= self::MAX_ADDRESSES) {
            $message = 'You can save at most ' . self::MAX_ADDRESSES . ' addresses. Delete one to add another.';

            return response()->json(['message' => $message], 422);
        }

        $address = DB::transaction(function () use ($request, $user, $count) {
            $data = $request->validated();

            // The first address is always the default
            $makeDefault = $count === 0 || $request->boolean('is_default');
            $data['is_default'] = $makeDefault;

            if ($makeDefault) {
                Address::where('user_id', $user->id)->update(['is_default' => false]);
            }

            return Address::create([...$data, 'user_id' => $user->id]);
        });

        return (new AddressResource($address))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $address)
    {
        return new AddressResource($this->owned($request, $address));
    }

    public function update(UpdateAddressRequest $request, string $address)
    {
        $item = $this->owned($request, $address);
        $data = $request->validated();

        DB::transaction(function () use ($request, $item, &$data) {
            if (array_key_exists('is_default', $data)) {
                if ($request->boolean('is_default')) {
                    Address::where('user_id', $item->user_id)
                        ->where('id', '!=', $item->id)
                        ->update(['is_default' => false]);
                    $data['is_default'] = true;
                } elseif ($item->is_default) {
                    // There must always be one default: ignore "false" on the default address
                    unset($data['is_default']);
                } else {
                    $data['is_default'] = false;
                }
            }

            $item->update($data);
        });

        return new AddressResource($item->fresh());
    }

    public function destroy(Request $request, string $address): JsonResponse
    {
        $item = $this->owned($request, $address);
        $wasDefault = $item->is_default;

        DB::transaction(function () use ($item, $wasDefault) {
            $item->delete();

            // Promote the most recent remaining address
            if ($wasDefault) {
                Address::where('user_id', $item->user_id)
                    ->orderByDesc('id')
                    ->first()?->update(['is_default' => true]);
            }
        });

        return response()->json(['message' => 'Address deleted.']);
    }

    public function setDefault(Request $request, string $address)
    {
        $item = $this->owned($request, $address);

        DB::transaction(function () use ($item) {
            Address::where('user_id', $item->user_id)->update(['is_default' => false]);
            $item->update(['is_default' => true]);
        });

        return new AddressResource($item->fresh());
    }
}
