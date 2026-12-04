<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class OrderShippedNotification extends QueuedShopNotification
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
            'type' => 'order_shipped',
            'title' => 'Order shipped',
            'message' => "Order {$this->order->order_number} has shipped.",
            'link' => "/orders/{$this->order->id}",
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your order has shipped')
            ->line("Order {$this->order->order_number} has shipped.")
            ->action('Track order', $this->frontendUrl("/orders/{$this->order->id}"));
    }
}
