<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Support\Notifier;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        // The answer is always the same, so nobody can find out which emails have an account
        $response = response()->json([
            'message' => 'If an account exists for that email, a password reset link has been sent.',
        ]);

        $user = User::where('email', $request->input('email'))->first();

        if (! $user || ! $user->is_active) {
            return $response;
        }

        $broker = Password::broker();

        // One link per minute for the same account
        if ($broker->getRepository()->recentlyCreatedToken($user)) {
            return $response;
        }

        Notifier::send($user, new ResetPasswordNotification($broker->createToken($user)));

        return $response;
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password]);
                $user->setRememberToken(Str::random(60));
                $user->save();

                // Log the account out everywhere
                $user->tokens()->delete();

                event(new PasswordReset($user));

                Notifier::send($user, new PasswordChangedNotification());
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            $message = 'This password reset link is invalid or has expired. Please request a new one.';

            return response()->json([
                'message' => $message,
                'errors' => ['token' => [$message]],
            ], 422);
        }

        return response()->json([
            'message' => 'Your password has been reset. You can now log in.',
        ]);
    }
}
