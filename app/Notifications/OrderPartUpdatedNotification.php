<?php

namespace App\Notifications;

use App\Models\VendorOrder;
use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Tells the customer when a seller confirms, ships, delivers or cancels their part of an order
class OrderPartUpdatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public VendorOrder $part, public string $event)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $part = $this->part->loadMissing(['order', 'items', 'vendor.vendorProfile']);
        $number = $part->order->order_number;
        $seller = $part->vendor?->vendorProfile?->business_name ?? 'The seller';

        [$subject, $intro] = match ($this->event) {
            'confirmed' => ["Order {$number} confirmed by the seller", "{$seller} confirmed your items and is getting them ready."],
            'shipped' => ["Your order {$number} has shipped", "{$seller} has shipped your items."],
            'delivered' => ["Your order {$number} was delivered", "Your items from {$seller} were delivered. We hope you enjoy them."],
            default => ["Part of your order {$number} was cancelled", "{$seller} could not fulfil part of your order and cancelled it."],
        };

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting('Hi ' . $notifiable->first_name . ',')
            ->line($intro);

        foreach ($part->items as $item) {
            $mail->line($item->quantity . ' x ' . $item->product_name);
        }

        if ($this->event === 'shipped') {
            if ($part->carrier) {
                $mail->line('Carrier: ' . $part->carrier);
            }
            if ($part->tracking_number) {
                $mail->line('Tracking number: ' . $part->tracking_number);
            }
        }

        if ($this->event === 'cancelled') {
            $mail->line('Reason: ' . ($part->cancel_reason ?: 'Not specified.'))
                ->line('You will not be charged for the cancelled items.');
        }

        return $mail->action('View your order', FrontendUrl::to('website', 'customer_order', ['id' => $part->order_id]));
    }
}
