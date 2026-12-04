<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Models\InventoryLog;
use App\Models\Product;
use App\Models\User;
use App\Notifications\LowStockNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class SendLowStockNotifications
{
    public function handle(OrderPlaced $event): void
    {
        $admins = User::query()->where('role', 'admin')->get();
        $crossings = InventoryLog::query()
            ->where('order_id', $event->order->id)
            ->where('reason', 'order')
            ->where('low_stock_crossed', true)
            ->whereNull('low_stock_notified_at')
            ->orderBy('product_id')
            ->get();

        foreach ($crossings as $crossing) {
            DB::transaction(function () use ($crossing, $admins): void {
                $lockedLog = InventoryLog::query()->lockForUpdate()->find($crossing->id);
                if (! $lockedLog || $lockedLog->low_stock_notified_at !== null) {
                    return;
                }

                $product = Product::withTrashed()->find($lockedLog->product_id);
                if (! $product) {
                    return;
                }

                $lockedLog->forceFill(['low_stock_notified_at' => now()])->save();
                Notification::send($admins, new LowStockNotification($product, $lockedLog->quantity_after));
            });
        }
    }
}
