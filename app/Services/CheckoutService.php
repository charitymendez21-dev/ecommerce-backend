<?php

namespace App\Services;

use App\Exceptions\CheckoutInventoryException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\InventoryLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CheckoutService
{
    public function __construct(private readonly OrderTotalsCalculator $totals) {}

    /**
     * @param  array{shipping_name: string, shipping_address: string, contact_number: string, payment_method: string, notes?: ?string}  $data
     */
    public function placeOrder(User $user, array $data): Order
    {
        return DB::transaction(function () use ($user, $data): Order {
            $cart = Cart::firstOrCreate(['user_id' => $user->id]);
            $cart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();
            $cartItems = $cart->items()->orderBy('product_id')->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty. Add an item before checking out.'],
                ]);
            }

            $lockedProducts = [];
            foreach ($cartItems as $item) {
                $lockedProducts[$item->product_id] = Product::withTrashed()
                    ->lockForUpdate()
                    ->find($item->product_id);
            }

            $cartItems = $cart->items()->orderBy('product_id')->lockForUpdate()->get();
            $problems = [];
            $lines = [];

            foreach ($cartItems as $item) {
                /** @var Product|null $product */
                $product = $lockedProducts[$item->product_id] ?? null;
                $category = $product
                    ? Category::withTrashed()->lockForUpdate()->find($product->category_id)
                    : null;
                $availableStock = $product?->stock_quantity ?? 0;

                if (
                    $product === null
                    || $product->trashed()
                    || $product->status !== 'active'
                    || $category === null
                    || $category->trashed()
                    || $category->status !== 'active'
                ) {
                    $problems[] = [
                        'product_id' => $item->product_id,
                        'product_name' => $product?->name ?? 'Unavailable product',
                        'requested' => $item->quantity,
                        'available' => $availableStock,
                        'reason' => 'This product or its category is no longer active.',
                    ];
                    continue;
                }

                if ($item->quantity > $availableStock) {
                    $problems[] = [
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'requested' => $item->quantity,
                        'available' => $availableStock,
                        'reason' => "Only {$availableStock} unit(s) are currently available.",
                    ];
                    continue;
                }

                $unitPrice = (string) ($product->sale_price ?? $product->price);
                $lines[] = [
                    'cart_item' => $item,
                    'product' => $product,
                    'unit_price' => $unitPrice,
                    'quantity' => $item->quantity,
                    'line_total' => $this->totals->lineTotal($unitPrice, $item->quantity),
                ];
            }

            if ($problems !== []) {
                throw new CheckoutInventoryException($problems);
            }

            $totals = $this->totals->calculate($lines);
            $order = $this->createOrder($user, $data, $totals);
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => 'pending',
                'changed_by' => $user->id,
                'note' => null,
                'created_at' => now(),
            ]);

            foreach ($lines as $line) {
                /** @var Product $product */
                $product = $line['product'];
                $quantityBefore = $product->stock_quantity;
                $quantityAfter = $quantityBefore - $line['quantity'];

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'unit_price' => $line['unit_price'],
                    'quantity' => $line['quantity'],
                    'line_total' => $line['line_total'],
                ]);

                $product->update(['stock_quantity' => $quantityAfter]);
                $product->inventoryLogs()->create([
                    'user_id' => $user->id,
                    'order_id' => $order->id,
                    'change' => -$line['quantity'],
                    'quantity_before' => $quantityBefore,
                    'quantity_after' => $quantityAfter,
                    'reason' => 'order',
                    'low_stock_crossed' => $quantityBefore > $product->low_stock_threshold
                        && $quantityAfter <= $product->low_stock_threshold,
                ]);
            }

            $cart->items()->delete();

            return $order->load([
                'items.product.images',
                'statusHistories.changedBy:id,name',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{subtotal: string, shipping_fee: string, tax: string, grand_total: string}  $totals
     */
    private function createOrder(User $user, array $data, array $totals): Order
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $orderNumber = 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(5));

            if (Order::query()->where('order_number', $orderNumber)->exists()) {
                continue;
            }

            try {
                return DB::transaction(fn (): Order => Order::create([
                    'order_number' => $orderNumber,
                    'user_id' => $user->id,
                    'status' => 'pending',
                    'payment_status' => 'unpaid',
                    'payment_method' => $data['payment_method'],
                    'shipping_name' => $data['shipping_name'],
                    'shipping_address' => $data['shipping_address'],
                    'contact_number' => $data['contact_number'],
                    'notes' => $data['notes'] ?? null,
                    'subtotal' => $totals['subtotal'],
                    'shipping_fee' => $totals['shipping_fee'],
                    'tax' => $totals['tax'],
                    'grand_total' => $totals['grand_total'],
                    'total' => $totals['grand_total'],
                ]));
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 4) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException('Unable to allocate a unique order number.');
    }
}
