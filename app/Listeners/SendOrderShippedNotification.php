<?php

namespace App\Listeners;

use App\Events\OrderShipped;
use App\Notifications\OrderShippedNotification;

class SendOrderShippedNotification
{
    public function handle(OrderShipped $event): void
    {
        $event->order->loadMissing('user')->user?->notify(new OrderShippedNotification($event->order));
    }
}
