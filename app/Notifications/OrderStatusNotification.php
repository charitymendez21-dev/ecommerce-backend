<?php

namespace App\Notifications;

use App\Enums\OrderStatus;
use App\Models\Order;

class OrderStatusNotification extends QueuedShopNotification
{
    public function __construct(private readonly Order $order, private readonly OrderStatus $status) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $isDelivered = $this->status === OrderStatus::Delivered;

        return [
            'type' => $isDelivered ? 'order_delivered' : 'order_cancelled',
            'title' => $isDelivered ? 'Order delivered' : 'Order cancelled',
            'message' => $isDelivered
                ? "Order {$this->order->order_number} was marked delivered."
                : "Order {$this->order->order_number} was cancelled.",
            'link' => "/orders/{$this->order->id}",
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
        ];
    }
}
