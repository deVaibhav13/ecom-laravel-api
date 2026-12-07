<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\VendorStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectVendorRequest;
use App\Models\VendorProfile;
use App\Notifications\VendorApprovedNotification;
use App\Notifications\VendorRejectedNotification;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VendorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $vendors = VendorProfile::with('user')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(15);

        return response()->json($vendors);
    }

    public function show(VendorProfile $vendor): JsonResponse
    {
        return response()->json($vendor->load('user', 'approver'));
    }

    public function approve(Request $request, VendorProfile $vendor): JsonResponse
    {
        $vendor->update([
            'status' => VendorStatus::Approved,
            'rejection_reason' => null,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $vendor->load('user');
        Notifier::send($vendor->user, new VendorApprovedNotification($vendor));

        return response()->json(['message' => 'Vendor approved.', 'vendor' => $vendor]);
    }

    public function reject(RejectVendorRequest $request, VendorProfile $vendor): JsonResponse
    {
        $vendor->update([
            'status' => VendorStatus::Rejected,
            'rejection_reason' => $request->reason,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        $vendor->load('user');
        Notifier::send($vendor->user, new VendorRejectedNotification($vendor));

        return response()->json(['message' => 'Vendor rejected.', 'vendor' => $vendor]);
    }
}
