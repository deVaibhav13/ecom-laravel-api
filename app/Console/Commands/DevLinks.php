<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

// For local testing without a mail inbox
class DevLinks extends Command
{
    protected $signature = 'dev:links {email}';

    protected $description = 'Local only: print a password reset token and an email verification link for a user';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('This command only runs when APP_ENV=local.');

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $token = Password::broker()->createToken($user);

        $verifyUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->line('Reset token: ' . $token);
        $this->line('Verify link: ' . $verifyUrl);

        return self::SUCCESS;
    }
}
