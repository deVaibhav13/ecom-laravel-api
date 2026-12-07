<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\FrontendUrl;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderPlacedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Order $order)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing('items');

        $mail = (new MailMessage)
            ->subject('Order ' . $order->order_number . ' confirmed')
            ->greeting('Hi ' . $notifiable->first_name . ',')
            ->line('Thank you for your order. The sellers will start preparing it now.')
            ->line('Order number: ' . $order->order_number);

        foreach ($order->items as $item) {
            $mail->line($item->quantity . ' x ' . $item->product_name . ': ' . Money::format($item->line_total));
        }

        if ((float) $order->discount_total > 0) {
            $mail->line('Discount (' . $order->coupon_code . '): -' . Money::format($order->discount_total));
        }

        $payment = $order->payment_method === 'cod' ? 'Cash on delivery' : ucfirst($order->payment_method);

        return $mail
            ->line('Total: ' . Money::format($order->grand_total) . ' (' . $payment . ')')
            ->line('Delivering to: ' . $order->ship_name . ', ' . $order->ship_address_line1 . ', ' . $order->ship_city . ' ' . $order->ship_postal_code)
            ->action('View your order', FrontendUrl::to('website', 'customer_order', ['id' => $order->id]));
    }
}
