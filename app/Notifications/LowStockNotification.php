<?php

namespace App\Notifications;

use App\Models\Product;
use Illuminate\Notifications\Messages\MailMessage;

class LowStockNotification extends QueuedShopNotification
{
    public function __construct(private readonly Product $product, private readonly int $remaining) {}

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
            'type' => 'low_stock',
            'title' => 'Low stock',
            'message' => "{$this->product->name} ({$this->product->sku}) has {$this->remaining} unit(s) remaining.",
            'link' => "/admin/products/{$this->product->id}/edit",
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'sku' => $this->product->sku,
            'remaining_quantity' => $this->remaining,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Low stock: '.$this->product->name)
            ->line("{$this->product->name} ({$this->product->sku}) has {$this->remaining} unit(s) remaining.")
            ->action('Edit product', $this->frontendUrl("/admin/products/{$this->product->id}/edit"));
    }
}
