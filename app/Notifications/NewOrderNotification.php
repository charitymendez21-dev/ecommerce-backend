<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;

class NewOrderNotification extends QueuedShopNotification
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
            'type' => 'new_order',
            'title' => 'New customer order',
            'message' => "{$this->order->user?->name} placed order {$this->order->order_number} for ".number_format((float) $this->order->grand_total, 2).'.',
            'link' => "/admin/orders/{$this->order->id}",
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'customer_id' => $this->order->user_id,
            'customer_name' => $this->order->user?->name,
            'total' => $this->order->grand_total,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New order: '.$this->order->order_number)
            ->line(($this->order->user?->name ?? 'A customer').' placed a new order.')
            ->line('Order total: '.number_format((float) $this->order->grand_total, 2))
            ->action('Review order', $this->frontendUrl("/admin/orders/{$this->order->id}"));
    }
}
