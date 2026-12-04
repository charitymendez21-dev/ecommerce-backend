<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Events\OrderShipped;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderStatusService
{
    /**
     * @var array<string, list<OrderStatus>>
     */
    private const TRANSITIONS = [
        'pending' => [OrderStatus::Processing, OrderStatus::Cancelled],
        'processing' => [OrderStatus::Shipped, OrderStatus::Cancelled],
        'shipped' => [OrderStatus::Delivered],
        'delivered' => [],
        'cancelled' => [],
    ];

    public function canTransition(OrderStatus|string $from, OrderStatus|string $to): bool
    {
        $fromStatus = $from instanceof OrderStatus ? $from : OrderStatus::tryFrom($from);
        $toStatus = $to instanceof OrderStatus ? $to : OrderStatus::tryFrom($to);

        return $fromStatus !== null
            && $toStatus !== null
            && in_array($toStatus, self::TRANSITIONS[$fromStatus->value], true);
    }

    public function canCustomerCancel(OrderStatus|string $from): bool
    {
        return $this->canTransition($from, OrderStatus::Cancelled)
            && ($from === OrderStatus::Pending || $from === OrderStatus::Pending->value);
    }

    /**
     * @return list<string>
     */
    public function allowedNextStatuses(OrderStatus|string $from): array
    {
        $fromStatus = $from instanceof OrderStatus ? $from : OrderStatus::tryFrom($from);
        if ($fromStatus === null) {
            return [];
        }

        return array_map(
            fn (OrderStatus $status): string => $status->value,
            self::TRANSITIONS[$fromStatus->value],
        );
    }

    public function transition(Order|int $order, OrderStatus|string $to, User $actor, ?string $note = null): Order
    {
        $orderId = $order instanceof Order ? $order->id : $order;
        $toStatus = $to instanceof OrderStatus ? $to : OrderStatus::tryFrom($to);
        if ($toStatus === null) {
            throw ValidationException::withMessages(['status' => ['The requested order status is invalid.']]);
        }

        [$updatedOrder, $fromStatus] = DB::transaction(function () use ($orderId, $toStatus, $actor, $note): array {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($orderId);
            $fromStatus = OrderStatus::tryFrom($lockedOrder->status);

            $customerCancellationDisallowed = $actor->role === 'customer'
                && $toStatus === OrderStatus::Cancelled
                && ($fromStatus === null || ! $this->canCustomerCancel($fromStatus));

            if (
                $fromStatus === null
                || ! $this->canTransition($fromStatus, $toStatus)
                || $customerCancellationDisallowed
            ) {
                $fromLabel = $lockedOrder->status;
                $message = $customerCancellationDisallowed
                    ? 'Customers may cancel only pending orders.'
                    : "Order cannot transition from {$fromLabel} to {$toStatus->value}.";
                throw ValidationException::withMessages([
                    'status' => [$message],
                ]);
            }

            if ($toStatus === OrderStatus::Cancelled) {
                $this->restoreInventory($lockedOrder, $actor);
            }

            $now = now();
            $updates = ['status' => $toStatus->value];
            if ($toStatus === OrderStatus::Shipped) {
                $updates['shipped_at'] = $now;
            } elseif ($toStatus === OrderStatus::Delivered) {
                $updates['delivered_at'] = $now;
                if ($lockedOrder->payment_method === 'cod') {
                    $updates['payment_status'] = 'paid';
                }
            } elseif ($toStatus === OrderStatus::Cancelled) {
                $updates['cancelled_at'] = $now;
            }

            $lockedOrder->forceFill($updates)->save();
            OrderStatusHistory::create([
                'order_id' => $lockedOrder->id,
                'from_status' => $fromStatus->value,
                'to_status' => $toStatus->value,
                'changed_by' => $actor->id,
                'note' => $note,
                'created_at' => $now,
            ]);

            return [$lockedOrder->fresh()->load([
                'user:id,name,email',
                'items.product.images',
                'statusHistories.changedBy:id,name',
            ]), $fromStatus];
        });

        event(new OrderStatusChanged($updatedOrder, $fromStatus, $toStatus, $actor));
        if ($toStatus === OrderStatus::Shipped) {
            event(new OrderShipped($updatedOrder));
        }

        return $updatedOrder;
    }

    private function restoreInventory(Order $order, User $actor): void
    {
        $items = $order->items()->orderBy('product_id')->lockForUpdate()->get();

        foreach ($items as $item) {
            $product = Product::withTrashed()->lockForUpdate()->findOrFail($item->product_id);
            $quantityBefore = $product->stock_quantity;
            $quantityAfter = $quantityBefore + $item->quantity;

            $product->update(['stock_quantity' => $quantityAfter]);
            $product->inventoryLogs()->create([
                'user_id' => $actor->id,
                'order_id' => $order->id,
                'change' => $item->quantity,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'reason' => 'cancel',
            ]);
        }
    }
}
