<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Notifications\OrderStatusNotification;

class SendOrderStatusNotification
{
    public function handle(OrderStatusChanged $event): void
    {
        $shouldNotifyCustomer = $event->to === OrderStatus::Delivered
            || ($event->to === OrderStatus::Cancelled && $event->actor->role === 'admin');

        if ($shouldNotifyCustomer) {
            $event->order->loadMissing('user')->user?->notify(
                new OrderStatusNotification($event->order, $event->to),
            );
        }
    }
}
