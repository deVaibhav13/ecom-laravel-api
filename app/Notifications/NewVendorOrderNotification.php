<?php

namespace App\Notifications;

use App\Models\VendorOrder;
use App\Support\FrontendUrl;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewVendorOrderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public VendorOrder $part)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $part = $this->part->loadMissing(['order', 'items']);

        $mail = (new MailMessage)
            ->subject('New order ' . $part->order->order_number)
            ->greeting('Hi ' . $notifiable->first_name . ',')
            ->line('You have a new order to confirm and ship.')
            ->line('Order number: ' . $part->order->order_number);

        foreach ($part->items as $item) {
            $mail->line($item->quantity . ' x ' . $item->product_name . ': ' . Money::format($item->line_total));
        }

        return $mail
            ->line('Your total: ' . Money::format($part->subtotal))
            ->line('Ship to: ' . $part->order->ship_city . ', ' . $part->order->ship_state)
            ->action('Open the order', FrontendUrl::to('vendor', 'vendor_order', ['id' => $part->id]));
    }
}
