<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Support\FrontendUrl;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    // The link in the email. It checks the signature, then sends the person to the frontend.
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::find($id);

        $go = fn (string $status) => redirect()->away(FrontendUrl::to(
            $user ? FrontendUrl::panelFor($user) : 'website',
            'email_verified',
            [],
            ['status' => $status]
        ));

        if (! $user || ! $request->hasValidSignature() || ! hash_equals(sha1($user->email), $hash)) {
            return $go('invalid');
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $go('success');
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->email_verified_at !== null) {
            return response()->json([
                'message' => 'Your email is already verified.',
                'verified' => true,
            ]);
        }

        Notifier::send($user, new VerifyEmailNotification());

        return response()->json([
            'message' => 'A new verification email has been sent.',
            'verified' => false,
        ]);
    }
}
