<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ChangePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());

        return response()->json([
            'message' => 'Profile updated.',
            'user' => $user->fresh()->load('vendorProfile'),
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->current_password, $user->password)) {
            $message = 'The current password is incorrect.';

            return response()->json([
                'message' => $message,
                'errors' => ['current_password' => [$message]],
            ], 422);
        }

        $user->update(['password' => $request->password]);

        // Log out every other device, keep the one making this request
        $current = $user->currentAccessToken();
        $tokens = $user->tokens();

        if ($current && isset($current->id)) {
            $tokens->where('id', '!=', $current->id);
        }

        $tokens->delete();

        return response()->json([
            'message' => 'Password changed. Your other devices have been logged out.',
        ]);
    }
}
