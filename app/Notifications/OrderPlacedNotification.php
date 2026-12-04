<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class OrderPlacedNotification extends QueuedShopNotification
{
    public function __construct(private readonly Order $order) {}

    public function via(object $notifiable): array
    {
        return $this->channels();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_placed',
            'title' => 'Order placed',
            'message' => "Order {$this->order->order_number} was placed. Total: ".number_format((float) $this->order->grand_total, 2),
            'link' => "/orders/{$this->order->id}",
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'total' => $this->order->grand_total,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Order received: '.$this->order->order_number)
            ->line('We received your order.')
            ->line('Order total: '.number_format((float) $this->order->grand_total, 2))
            ->action('View order', $this->frontendUrl("/orders/{$this->order->id}"));
    }
}
