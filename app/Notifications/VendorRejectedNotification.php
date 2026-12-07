<?php

namespace App\Notifications;

use App\Models\VendorProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VendorRejectedNotification extends Notification implements ShouldQueue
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
            ->subject('Update on your seller application')
            ->greeting('Hi ' . $notifiable->first_name . ',')
            ->line('We could not approve the seller application for ' . $this->profile->business_name . ' at this time.')
            ->line('Reason: ' . ($this->profile->rejection_reason ?: 'Not specified.'))
            ->line('If you think this is a mistake, please contact support.');
    }
}
