<?php

namespace App\Notifications;

use App\Models\VendorProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VendorApplicationReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public VendorProfile $profile)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('We received your seller application')
            ->greeting('Hi ' . $notifiable->first_name . ',')
            ->line('Thank you for applying to sell with us as ' . $this->profile->business_name . '.')
            ->line('Our team will review your application. We will email you as soon as there is a decision. You can log in after your application is approved.');
    }
}
