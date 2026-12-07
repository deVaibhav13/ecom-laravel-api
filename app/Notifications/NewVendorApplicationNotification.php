<?php

namespace App\Notifications;

use App\Models\VendorProfile;
use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewVendorApplicationNotification extends Notification implements ShouldQueue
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
        $profile = $this->profile->loadMissing('user');

        return (new MailMessage)
            ->subject('New seller application')
            ->greeting('Hi ' . $notifiable->first_name . ',')
            ->line($profile->business_name . ' applied to sell on the marketplace.')
            ->line('Contact: ' . $profile->user->full_name . ' (' . $profile->user->email . ')')
            ->line('City: ' . $profile->city . ', ' . $profile->state)
            ->action('Review applications', FrontendUrl::to('admin', 'admin_vendors', [], ['status' => 'pending']));
    }
}
