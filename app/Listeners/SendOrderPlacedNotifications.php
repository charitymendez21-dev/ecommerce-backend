<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderPlacedNotification;
use Illuminate\Support\Facades\Notification;

class SendOrderPlacedNotifications
{
    public function handle(OrderPlaced $event): void
    {
        $order = $event->order->loadMissing('user');
        $order->user?->notify(new OrderPlacedNotification($order));

        $admins = User::query()->where('role', 'admin')->get();
        Notification::send($admins, new NewOrderNotification($order));
    }
}
