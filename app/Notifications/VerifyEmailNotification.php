<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The link opens the API, which verifies the email and sends the person on to the frontend
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->email),
        ]);

        return (new MailMessage)
            ->subject('Verify your email address')
            ->greeting('Hi ' . $notifiable->first_name . ',')
            ->line('Please confirm that this is your email address.')
            ->action('Verify email', $url)
            ->line('This link expires in 60 minutes. If you did not create an account, you can ignore this email.');
    }
}
