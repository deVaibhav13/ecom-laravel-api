<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\VendorRegisterRequest;
use App\Models\User;
use App\Notifications\NewVendorApplicationNotification;
use App\Notifications\VendorApplicationReceivedNotification;
use App\Notifications\VerifyEmailNotification;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        unset($data['password_confirmation']);

        $user = User::create([
            ...$data,
            'role' => UserRole::Customer,
        ]);

        $token = $user->createToken('website')->plainTextToken;

        Notifier::send($user, new VerifyEmailNotification());

        return response()->json(['user' => $user, 'token' => $token], 201);
    }

    public function vendorRegister(VendorRegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'role' => UserRole::Vendor,
            ]);

            $user->vendorProfile()->create([
                'business_name' => $data['business_name'],
                'business_phone' => $data['business_phone'] ?? null,
                'tax_number' => $data['tax_number'] ?? null,
                'address_line' => $data['address_line'],
                'city' => $data['city'],
                'state' => $data['state'],
                'postal_code' => $data['postal_code'],
                'status' => VendorStatus::Pending,
            ]);

            return $user;
        });

        $profile = $user->vendorProfile;

        Notifier::send($user, new VerifyEmailNotification());
        Notifier::send($user, new VendorApplicationReceivedNotification($profile));

        $admins = User::where('role', UserRole::SuperAdmin->value)->where('is_active', true)->get();
        Notifier::send($admins, new NewVendorApplicationNotification($profile));

        return response()->json([
            'message' => 'Application submitted. You can log in after the admin approves it.',
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Invalid email or password.'], 422);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Your account is disabled.'], 403);
        }

        $allowed = match ($request->panel) {
            'admin' => $user->role === UserRole::SuperAdmin,
            'vendor' => $user->role === UserRole::Vendor,
            'website' => $user->role === UserRole::Customer,
        };

        if (! $allowed) {
            return response()->json(['message' => 'You cannot log in to this panel.'], 403);
        }

        if ($user->role === UserRole::Vendor) {
            $profile = $user->vendorProfile;

            if (! $profile || $profile->status === VendorStatus::Pending) {
                return response()->json(['message' => 'Your application is pending approval.'], 403);
            }

            if ($profile->status === VendorStatus::Rejected) {
                return response()->json([
                    'message' => 'Your application was rejected.',
                    'reason' => $profile->rejection_reason,
                ], 403);
            }
        }

        $token = $user->createToken($request->panel)->plainTextToken;

        return response()->json([
            'user' => $user->load('vendorProfile'),
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($request->user()->load('vendorProfile'));
    }
}
