<?php

namespace App\Notifications;

use App\Models\VendorProfile;
use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VendorApprovedNotification extends Notification implements ShouldQueue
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
            ->subject('Your seller account is approved')
            ->greeting('Good news, ' . $notifiable->first_name . '!')
            ->line($this->profile->business_name . ' has been approved. You can now log in to the seller panel and add your products.')
            ->action('Log in to the seller panel', FrontendUrl::to('vendor', 'vendor_login'));
    }
}
